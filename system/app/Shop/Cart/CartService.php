<?php

declare(strict_types=1);

namespace App\Shop\Cart;

use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ProductMarkup;
use App\Shop\Tax\Taxation;
use App\Shop\Tax\Taxes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The cart of a visitor: kept on the server, the browser has only a random
 * token in a cookie (needed for the shop to work, so no consent is asked).
 */
final readonly class CartService
{
    public const string COOKIE = 'cms_cart';

    /** How many are in it, for the header of the stored pages: their script reads it. */
    public const string COUNT = 'cms_cart_count';

    public const int DAYS = 30;

    /** The hours the data typed at a checkout stays without an order. */
    public const int TYPED_HOURS = 48;

    public const int MAX_LINES = 50;

    public const int MAX_QUANTITY = 999;

    public function __construct(private ShopSettings $shop, private Locales $locales, private PublicUrls $urls, private Taxes $taxes) {}

    public function find(Request $request): ?Cart
    {
        $token = $request->cookies->get(self::COOKIE);

        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1
            ? Cart::query()->where(fn ($query) => $query->where('token_hash', hash('sha256', $token))->orWhere('remind_token_hash', hash('sha256', $token)))->where('updated_at', '>', now()->subDays(self::DAYS))->first()
            : null;
    }

    /** @return array{Cart, list<Cookie>} */
    public function start(): array
    {
        $token = Str::random(40);
        $cart = new Cart;
        $cart->token_hash = hash('sha256', $token);
        $cart->locale = $this->locales->current();
        $cart->save();

        return [$cart, [$this->cookie(self::COOKIE, $token, httpOnly: true)]];
    }

    /**
     * The same cart in this browser, by the token of a reminder's link. The
     * browser it was made in keeps it: a mail scanner opens the link too.
     *
     * @return list<Cookie>
     */
    public function reopen(string $token): array
    {
        return [$this->cookie(self::COOKIE, $token, httpOnly: true)];
    }

    /** False when it cannot be bought now. */
    /** @param list<array{id: string, type: string, label: string, value: string, upload?: string}> $custom checked by CustomData */
    public function add(Cart $cart, string $variantId, int $quantity, array $custom = []): bool
    {
        $variant = Variant::query()->with('product')->whereKey($variantId)->first();

        if ($variant === null || $quantity < 1 || $this->most($variant) === 0 || ! $this->entries(collect([$variant]))->has($variant->product->translation_group)) {
            return false;
        }

        $hash = $custom === [] ? '' : sha1((string) json_encode($custom));

        return DB::transaction(function () use ($cart, $variant, $quantity, $custom, $hash): bool {
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
            $item = CartItem::query()->where('cart_id', $cart->id)->where('variant_id', $variant->id)->where('custom_hash', $hash)->first();

            if ($item === null && $cart->items()->count() >= self::MAX_LINES) {
                return false;
            }

            $item ??= (new CartItem)->forceFill(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 0, 'custom' => $custom ?: null, 'custom_hash' => $hash]);
            // More than there is: the cart says how many were left (basket()).
            $item->quantity = min(self::MAX_QUANTITY, $item->quantity + $quantity);
            $item->save();
            $cart->touch();

            return true;
        });
    }

    /** @param array<array-key, int> $quantities by cart item; zero takes it out */
    public function change(Cart $cart, array $quantities): void
    {
        foreach ($cart->items()->get() as $item) {
            $quantity = $quantities[$item->id] ?? null;

            if ($quantity !== null) {
                $quantity < 1 ? $item->delete() : $item->forceFill(['quantity' => min(self::MAX_QUANTITY, $quantity)])->save();
            }
        }

        $cart->touch();
    }

    /** What can still be bought of it, with the VAT of the customer; the rest is taken out, and said. */
    public function basket(Cart $cart, ?Taxation $tax = null): Basket
    {
        $tax ??= $this->taxes->home();
        $items = $cart->items()->with('variant.product')->get();
        $entries = $this->entries($items->map(fn (CartItem $item): Variant => $item->variant));
        $currency = $this->shop->currency();
        $lines = [];
        $notes = [];
        $physical = false;
        $digital = true;

        foreach ($items as $item) {
            $variant = $item->variant;
            $product = $variant->product;
            $entry = $entries->get($product->translation_group);
            $most = $this->most($variant);

            if (! $entry instanceof Entry || $most === 0) {
                $item->delete();
                $notes[] = $entry instanceof Entry ? (string) __('shop_public.cart.gone', ['name' => $entry->title]) : (string) __('shop_public.cart.gone_unknown');

                continue;
            }

            if ($most !== null && $item->quantity > $most) {
                $item->forceFill(['quantity' => $most])->save();
                $notes[] = (string) __('shop_public.cart.fewer', ['name' => $entry->title, 'count' => $most]);
            }

            $rate = $tax->rate($product->vat, $product->kind);
            $physical = $physical || $product->kind === 'physical';
            $digital = $digital && $product->kind === 'download';
            $lines[] = new Line(
                kind: 'item',
                name: $entry->title,
                quantity: $item->quantity,
                unitNet: (int) $variant->currentNet(),
                unitGross: Price::gross((int) $variant->currentNet(), $rate, $currency),
                rate: $rate,
                vat: $tax->name($product->vat, $product->kind),
                variant: $this->choice($product, $variant),
                variantId: $variant->id,
                sku: $variant->sku,
                url: $this->urls->entry($entry),
                media: $variant->media_id ?? ReferenceField::ids($entry->fields[ProductMarkup::IMAGES] ?? null)[0] ?? null,
                most: $most,
                // A download is performed at once: the customer consents to losing the right (45/2014. Korm. r. 29. § m).
                noWithdrawal: $product->no_withdrawal || $product->kind === 'download',
                productKind: $product->kind,
                key: (string) $item->id,
                custom: $item->custom ?? [],
                entry: $entry->id,
                onSale: $variant->isOnSale(),
                weight: $product->kind === 'physical' ? (int) $variant->weight : 0,
            );
        }

        return new Basket($lines, $notes, $physical, $digital && $lines !== []);
    }

    public function count(int $items): Cookie
    {
        return $this->cookie(self::COUNT, (string) $items, httpOnly: false);
    }

    /** @return list<Cookie> */
    public function forget(): array
    {
        return array_map(fn (string $name): Cookie => Cookie::create($name, null, 1, '/'), [self::COOKIE, self::COUNT]);
    }

    /** A coupon already checked (Coupons::check), or none. */
    public function setCoupon(Cart $cart, ?string $code): void
    {
        $cart->forceFill(['coupon_code' => $code])->save();
    }

    /** Carts nobody came back to, with what was typed at their checkout. */
    public function purge(): int
    {
        // What was typed at a checkout that was left: kept longer only for who asked for a reminder.
        Cart::query()->whereNotNull('checkout')->whereNull('remind_from')->where('updated_at', '<', now()->subHours(self::TYPED_HOURS))->update(['checkout' => null]);

        return Value::int(Cart::query()->where('updated_at', '<', now()->subDays(self::DAYS))->delete());
    }

    /** Null: as many as you like; zero: not for sale. */
    private function most(Variant $variant): ?int
    {
        return match (true) {
            ! $variant->enabled || $variant->net_price === null => 0,
            ! $variant->product->track_stock => null,
            default => max(0, $variant->stock),
        };
    }

    /**
     * The public page of each product, in the language drawn or else in the
     * site's own; without one it is not for sale.
     *
     * @param  Collection<int, Variant>  $variants
     * @return Collection<string, Entry> by translation group
     */
    private function entries(Collection $variants): Collection
    {
        $order = [$this->locales->current(), $this->locales->default()];
        $found = Entry::query()->where('type', ProductService::TYPE)
            ->whereIn('translation_group', $variants->map(fn (Variant $variant): string => $variant->product->translation_group)->unique()->values())
            ->whereIn('locale', $order)->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))->get();

        return collect($found->sortBy(fn (Entry $entry): int => (int) array_search($entry->locale, $order, true))->unique('translation_group')->keyBy('translation_group')->all());
    }

    private function choice(Product $product, Variant $variant): string
    {
        $chosen = explode('-', $variant->choice);
        $names = [];

        foreach ($product->options ?? [] as $option) {
            foreach ($option['values'] as $value) {
                if (in_array($value['id'], $chosen, true)) {
                    $names[] = Product::nameIn($value['name'], $this->locales->current(), $this->locales->default());
                }
            }
        }

        return implode(' / ', $names);
    }

    private function cookie(string $name, string $value, bool $httpOnly): Cookie
    {
        return Cookie::create($name, $value, now()->addDays(self::DAYS), '/', null, str_starts_with(config()->string('app.url'), 'https://'), $httpOnly, false, Cookie::SAMESITE_LAX);
    }
}
