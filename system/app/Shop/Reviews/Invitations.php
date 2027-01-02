<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Core\System\Value;
use App\Shop\Mail\ReviewInvitationMail;
use App\Shop\Orders\Order;
use App\Shop\Products\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The page where a customer says what they think of what they bought, by the
 * signed link of their order, and the one letter that takes them there: only
 * to who asked for it at the checkout.
 */
final readonly class Invitations
{
    /** Letters in one run of the cron. */
    private const int BATCH = 20;

    /** After this nobody remembers. */
    private const int OPEN_DAYS = 730;

    public function __construct(private ReviewSettings $settings, private PublicUrls $urls) {}

    public function ask(): ?string
    {
        return $this->settings->invites() ? (string) __('shop_public.reviews.consent') : null;
    }

    public function agree(Order $order): void
    {
        DB::table('shop_review_invitations')->insertOrIgnore(['order_id' => $order->id, 'created_at' => now()]);
    }

    /** The order is completed: the letter goes some days later, when they have used it. */
    public function changed(Order $order): void
    {
        if ($order->status === 'completed') {
            DB::table('shop_review_invitations')->where('order_id', $order->id)->whereNull('send_at')->update(['send_at' => now()->addDays($this->settings->inviteDays())]);
        }
    }

    /** @return int letters sent */
    public function send(): int
    {
        if (! $this->settings->invites()) {
            return 0;
        }

        $sent = 0;

        foreach (DB::table('shop_review_invitations')->whereNull('sent_at')->where('send_at', '<=', now())->orderBy('send_at')->limit(self::BATCH)->pluck('order_id') as $id) {
            // Never twice, even if the letter cannot go.
            $mine = DB::table('shop_review_invitations')->where('order_id', $id)->whereNull('sent_at')->update(['sent_at' => now()]) === 1;
            $order = $mine ? Order::query()->find(Value::string($id)) : null;

            if ($order !== null && $this->isOpen($order) && $order->email !== '' && $this->waiting($order) !== []) {
                Mail::to($order->email)->locale($order->locale)->queue(new ReviewInvitationMail($order->id));
                $sent++;
            }
        }

        return $sent;
    }

    /** The order behind a link; null when it is not one of ours, or not to be reviewed. */
    public function order(string $token): ?Order
    {
        if (! $this->settings->isEnabled() || preg_match('/^([0-9a-z]{26})-[0-9a-f]{40}$/', $token, $match) !== 1) {
            return null;
        }

        $order = Order::query()->with('lines')->find($match[1]);

        return $order !== null && hash_equals(self::token($order), $token) && $this->isOpen($order) ? $order : null;
    }

    public function address(Order $order): string
    {
        return $this->urls->to('/'.ReviewPages::PATH.'/'.self::token($order), $order->locale);
    }

    public function isOpen(Order $order): bool
    {
        return $order->isBought() && $order->anonymized_at === null && $order->created_at->gte(now()->subDays(self::OPEN_DAYS));
    }

    /** @return list<Entry> the products of the order it has no review of yet, in its language when there is one */
    public function waiting(Order $order): array
    {
        $groups = array_diff(self::groups($order), Value::strings(Review::query()->where('order_id', $order->id)->pluck('product_group')->all()));
        $pages = Entry::query()->where('type', ProductService::TYPE)->whereIn('translation_group', $groups)->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))->open()->orderBy('title')->get()->groupBy('translation_group');

        return array_values($pages->map(fn ($found): Entry => $found->firstWhere('locale', $order->locale) ?? $found->firstOrFail())->all());
    }

    /** @return list<string> the products of an order */
    public static function groups(Order $order): array
    {
        /** @var list<string> */
        return DB::table('shop_order_lines')->join('shop_variants', 'shop_variants.id', '=', 'shop_order_lines.variant_id')->join('shop_products', 'shop_products.id', '=', 'shop_variants.product_id')
            ->where('shop_order_lines.order_id', $order->id)->where('shop_order_lines.kind', 'item')->distinct()->pluck('shop_products.translation_group')->all();
    }

    /** With the secret of the order in it: a new one (anonymising) ends the link. */
    private static function token(Order $order): string
    {
        return $order->id.'-'.substr(hash_hmac('sha256', "review|{$order->id}|{$order->token}", config()->string('app.key')), 0, 40);
    }
}
