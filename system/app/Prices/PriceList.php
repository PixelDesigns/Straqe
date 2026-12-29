<?php

declare(strict_types=1);

namespace App\Prices;

use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Prices\Models\PriceVersion;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The prices of the site in one place (D-180): groups of prices, each named
 * by a sign ("{price.website}") that stands in the texts. Changed in a draft,
 * live all at once; earlier ones can be taken back. Only this class writes it.
 *
 * An amount is what the visitor sees, tax included where there is any.
 *
 * @phpstan-type Item array{id: string, name: array<string, string>, amount: string|null, from: bool, unit: array<string, string>, note: array<string, string>, instead: array<string, string>}
 * @phpstan-type Group array{id: string, name: array<string, string>, items: list<Item>}
 */
#[Singleton]
final class PriceList
{
    public const string KIND = 'price';

    public const string ID = '/^[a-z][a-z0-9_]{0,39}$/';

    /** Earlier lists to go back to. */
    private const int KEPT = 50;

    private const array TEXTS = ['name', 'unit', 'note', 'instead'];

    private ?PriceVersion $live = null;

    private bool $isRead = false;

    /** @var array<string, Item>|null */
    private ?array $byId = null;

    /** @var (Closure(): string)|null */
    private ?Closure $currencyOf = null;

    public function __construct(private readonly ActivityLogger $log, private readonly Locales $locales) {}

    /** With a shop there is one currency: that of the shop. */
    public function followCurrency(Closure $currency): void
    {
        $this->currencyOf = $currency;
    }

    public function followsCurrency(): bool
    {
        return $this->currencyOf !== null;
    }

    public function live(): ?PriceVersion
    {
        if (! $this->isRead) {
            $this->live = PriceVersion::query()->whereNotNull('published_at')->latest('published_at')->latest('id')->first();
            $this->isRead = true;
        }

        return $this->live;
    }

    public function draft(): ?PriceVersion
    {
        return PriceVersion::query()->whereNull('published_at')->first();
    }

    public function currency(?PriceVersion $of = null): string
    {
        return $this->currencyOf !== null ? ($this->currencyOf)() : ($of ?? $this->live())->currency ?? 'HUF';
    }

    /** @return list<Group> */
    public function groups(): array
    {
        return $this->live()->items ?? [];
    }

    /** @return Item|null */
    public function find(string $id): ?array
    {
        $this->byId ??= self::byId($this->groups());

        return $this->byId[$id] ?? null;
    }

    /**
     * @param  list<Group>  $groups
     * @return array<string, Item>
     */
    public static function byId(array $groups): array
    {
        return array_column(array_merge([], ...array_column($groups, 'items')), null, 'id');
    }

    /** What stands for the sign; null when there is no such price. */
    public function text(string $id, string $locale): ?string
    {
        $item = $this->find($id);

        return $item === null ? null : $this->shown($item, $locale, $this->currency());
    }

    /**
     * "from 350,000 Ft", "9,900 Ft / month", or the words in the place of a price.
     *
     * @param  Item  $item
     */
    public function shown(array $item, string $locale, string $currency): string
    {
        $amount = $item['amount'] === null ? null : Price::parse($item['amount']);

        if ($amount === null) {
            return $this->in($item['instead'], $locale);
        }

        $price = Price::format($amount, $currency, $locale);
        $unit = $this->in($item['unit'], $locale);

        return ($item['from'] ? (string) __('prices_public.from', ['price' => $price], $locale) : $price).($unit === '' ? '' : ' '.$unit);
    }

    /** @param array<string, string> $texts */
    public function in(array $texts, string $locale): string
    {
        return ($texts[$locale] ?? '') !== '' ? $texts[$locale] : ($texts[$this->locales->default()] ?? '');
    }

    /**
     * Keeps the list as a draft; one that is the same as the live list is no draft.
     *
     * @param  list<array{id: string|null, name: array<string, string|null>, items: list<array{id: string|null, name: array<string, string|null>, amount: string|null, from: bool, unit?: array<string, string|null>, note?: array<string, string|null>, instead?: array<string, string|null>}>}>  $groups  checked by PriceListRequest
     */
    public function save(array $groups, string $currency, User $user): void
    {
        $clean = $this->clean($groups);
        $live = $this->live();
        $draft = $this->draft();

        if ($live === null ? $clean === [] : ($live->items === $clean && $live->currency === $currency)) {
            $draft?->delete();

            return;
        }

        ($draft ?? new PriceVersion)->forceFill(['items' => $clean, 'currency' => $currency, 'user_id' => $user->id])->save();
    }

    public function discard(): void
    {
        $this->draft()?->delete();
    }

    /** An earlier list as the draft: it is looked over before it is live again. */
    public function takeBack(PriceVersion $version, User $user): void
    {
        ($this->draft() ?? new PriceVersion)->forceFill(['items' => $version->items, 'currency' => $version->currency, 'user_id' => $user->id])->save();
    }

    public function publish(User $user): bool
    {
        $isDone = DB::transaction(function () use ($user): bool {
            $draft = PriceVersion::query()->whereNull('published_at')->lockForUpdate()->first();

            if ($draft === null) {
                return false;
            }

            $draft->forceFill(['published_at' => now(), 'user_id' => $user->id])->save();
            $old = PriceVersion::query()->whereNotNull('published_at')->latest('published_at')->latest('id')->skip(self::KEPT)->take(100)->pluck('id');
            PriceVersion::query()->whereKey($old)->delete();
            $this->log->log('prices.published', $draft, [], $user);
            $this->live = $draft;
            $this->isRead = true;
            $this->byId = null;
            // The products that take their price from here, in the same step.
            event(new PricesPublished);

            return true;
        });

        if ($isDone) {
            event(new PublicContentChanged);
        }

        return $isDone;
    }

    /**
     * What the draft changes, for the one who is about to publish it.
     *
     * @return list<array{id: string, name: string, kind: string, before: string, after: string, percent: float|null}>
     */
    public function changes(PriceVersion $draft): array
    {
        $locale = $this->locales->default();
        $before = self::byId($this->groups());
        $after = self::byId($draft->items);
        $changes = [];

        foreach ([...$after, ...$before] as $id => $any) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;
            $was = $old === null ? '' : $this->shown($old, $locale, $this->currency());
            $is = $new === null ? '' : $this->shown($new, $locale, $this->currency($draft));
            $kind = match (true) {
                $old === null => 'new',
                $new === null => 'gone',
                $was !== $is => 'price',
                $old !== $new => 'text',
                default => null,
            };

            if ($kind === null) {
                continue;
            }

            [$from, $to] = [Price::parse((string) ($old['amount'] ?? '')), Price::parse((string) ($new['amount'] ?? ''))];
            $changes[] = [
                'id' => $id, 'name' => $this->in(($new ?? $old ?? $any)['name'], $locale), 'kind' => $kind, 'before' => $was, 'after' => $is,
                'percent' => $kind === 'price' && $from !== null && $from > 0 && $to !== null && $from !== $to && $this->currency() === $this->currency($draft) ? round(($to - $from) * 100 / $from, 1) : null,
            ];
        }

        return $changes;
    }

    /**
     * @param  list<array{id: string|null, name: array<string, string|null>, items: list<array{id: string|null, name: array<string, string|null>, amount: string|null, from: bool, unit?: array<string, string|null>, note?: array<string, string|null>, instead?: array<string, string|null>}>}>  $groups
     * @return list<Group>
     */
    private function clean(array $groups): array
    {
        $locales = $this->locales->all();
        // No backslash: the texts stand in the data for search engines too (Placeholders).
        $texts = fn (?array $given): array => array_filter(array_map(
            fn (mixed $text): string => trim((string) preg_replace('/\s+/u', ' ', str_replace('\\', '/', is_string($text) ? $text : ''))),
            array_intersect_key($given ?? [], array_flip($locales)),
        ), fn (string $text): bool => $text !== '');
        $taken = array_filter([...array_column($groups, 'id'), ...array_column(array_merge([], ...array_column($groups, 'items')), 'id')]);
        $clean = [];

        foreach ($groups as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $words = array_map(fn (string $key): array => $texts($item[$key] ?? null), array_combine(self::TEXTS, self::TEXTS));
                $items[] = [
                    'id' => $item['id'] ?? $this->newId($words['name'], $taken),
                    'name' => $words['name'],
                    'amount' => $item['amount'] === null ? null : Price::decimal((int) Price::parse($item['amount'])),
                    'from' => $item['from'],
                    'unit' => $words['unit'],
                    'note' => $words['note'],
                    'instead' => $words['instead'],
                ];
            }

            $name = $texts($group['name']);
            $clean[] = ['id' => $group['id'] ?? $this->newId($name, $taken), 'name' => $name, 'items' => $items];
        }

        return $clean;
    }

    /**
     * Made of its first name, and never changed after: it stands in the texts.
     *
     * @param  array<string, string>  $name
     * @param  array<int, string>  $taken
     */
    private function newId(array $name, array &$taken): string
    {
        $base = ltrim(rtrim(mb_substr(Str::slug($this->in($name, $this->locales->default()), '_'), 0, 34), '_'), '0123456789_') ?: 'ar';
        $id = $base;

        for ($number = 2; in_array($id, $taken, true); $number++) {
            $id = "{$base}_{$number}";
        }

        return $taken[] = $id;
    }
}
