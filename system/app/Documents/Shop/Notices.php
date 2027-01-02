<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Http\SameOrigin;
use App\Core\Http\SiteUrl;
use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use App\Core\System\Value;
use App\Documents\DocumentAccess;
use App\Documents\Models\Document;
use App\Documents\Shop\Mail\ReleaseMail;
use App\Documents\Shop\Models\Consent;
use App\Documents\Storefront\DocumentMarkup;
use App\Documents\Storefront\DocumentPages;
use App\Shop\Orders\Order;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells customers who asked for it that a document of what they bought has a
 * new release. The site sends it with a button: a corrected spelling is not
 * worth a letter. Nobody hears of a release twice.
 */
final readonly class Notices implements PersonalDataSource
{
    /** "/dokumentum/ertesites/{consent}": where a customer ends it. */
    public const string PATH = 'ertesites';

    /** Letters put in the queue at once; the rest with the next press. */
    private const int BATCH = 1000;

    public function __construct(private ProductDocuments $products, private PublicUrls $urls) {}

    /** @param list<string> $variantIds */
    public function ask(array $variantIds): ?string
    {
        $ids = $this->products->ofVariants($variantIds);

        return $ids !== [] && Document::query()->whereKey($ids)->whereIn('access', [DocumentAccess::ALL, Buyers::ACCESS])->whereNotNull('current_release_id')->exists() ? (string) __('documents_public.shop.consent') : null;
    }

    public function agree(Order $order): void
    {
        Consent::query()->insertOrIgnore(['id' => strtolower((string) Str::ulid()), 'order_id' => $order->id, 'email' => mb_strtolower((string) $order->email), 'locale' => $order->locale, 'created_at' => now()]);
    }

    /** @return list<Consent> one for each address that has not heard of the current release */
    public function waiting(Document $document): array
    {
        if ($document->current_release_id === null || ! in_array($document->access, [DocumentAccess::ALL, Buyers::ACCESS], true)) {
            return [];
        }

        $release = $document->current_release_id;
        $told = DB::table('document_notices')->where('release_id', $release)->pluck('email_hash')->flip();
        $waiting = [];

        $orders = Order::query()->bought()->select('id')->where(fn ($some) => $some
            ->whereIn('id', DB::table('document_orders')->select('order_id')->where('document_id', $document->id))
            ->orWhereIn('id', DB::table('shop_order_lines')->select('order_id')->whereIn('variant_id', $this->products->variantsOf($document->id))));

        foreach (Consent::query()->whereIn('order_id', $orders)
            // Whoever bought it with this very release has it already.
            ->whereNotIn('order_id', DB::table('document_orders')->select('order_id')->where('document_id', $document->id)->where('release_id', $release))->orderByDesc('id')->lazy(500) as $consent) {
            $told->has(self::hash($consent->email)) ?: $waiting[$consent->email] ??= $consent;
        }

        return array_values($waiting);
    }

    public function send(Document $document): int
    {
        $sent = 0;

        foreach (array_slice($this->waiting($document), 0, self::BATCH) as $consent) {
            // Pressed twice at the same time: only the one that wrote it down sends it.
            if (DB::table('document_notices')->insertOrIgnore(['release_id' => $document->current_release_id, 'email_hash' => self::hash($consent->email), 'created_at' => now()]) === 1) {
                Mail::to($consent->email)->locale($consent->locale)->queue(new ReleaseMail($consent->id, $document->id));
                $sent++;
            }
        }

        return $sent;
    }

    /** The page of a consent, with the button that ends it; the link alone does nothing. */
    public function page(Request $request, string $token): ModulePage|Response|null
    {
        $consent = preg_match('/^([0-9a-z]{26})-[0-9a-f]{40}$/', $token, $match) === 1 && hash_equals(self::token($match[1]), $token) ? Consent::query()->find($match[1]) : false;

        if ($consent === false) {
            return null;
        }

        $address = $this->urls->to('/'.DocumentPages::PATH.'/'.self::PATH.'/'.$token);

        if ($consent !== null && $request->isMethod('POST') && SameOrigin::passes($request)) {
            $this->erase($consent->email);

            return new RedirectResponse($address, 303);
        }

        $e = fn (string $key): string => htmlspecialchars((string) __("documents_public.shop.{$key}"), ENT_QUOTES, 'UTF-8');

        return new ModulePage((string) __('documents_public.shop.notices'), '<style>'.DocumentMarkup::css().'</style><div class="b-doc-page is-own" data-cms-documents><h1>'.$e('notices').'</h1>'
            .($consent === null ? '<p role="status">'.$e('ended').'</p>' : '<p>'.$e('end_help').'</p><form method="post" action="'.htmlspecialchars($address, ENT_QUOTES, 'UTF-8').'"><button class="b-button" type="submit">'.$e('end').'</button></form>').'</div>', private: true);
    }

    public function address(Consent $consent): string
    {
        return SiteUrl::to($this->urls->to('/'.DocumentPages::PATH.'/'.self::PATH.'/'.self::token($consent->id), $consent->locale));
    }

    public function label(): string
    {
        return (string) __('documents.shop.privacy');
    }

    public function find(string $email): array
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? [] : array_values(EmailMatch::on(Consent::query(), $email)->latest()->get()->map(fn (Consent $one): array => [
            'id' => $one->id, 'title' => (string) __('documents.shop.privacy'), 'date' => $one->created_at->format('Y-m-d H:i'), 'fields' => [(string) __('documents.readers.email') => $one->email], 'files' => [],
        ])->all());
    }

    public function erase(string $email): int
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? 0 : Value::int(EmailMatch::on(Consent::query(), $email)->delete());
    }

    public function purge(CarbonInterface $before): int
    {
        return Value::int(Consent::query()->where('created_at', '<', $before)->delete());
    }

    private static function hash(string $email): string
    {
        return hash_hmac('sha256', $email, config()->string('app.key'));
    }

    private static function token(string $id): string
    {
        return strtolower($id).'-'.substr(hash_hmac('sha256', 'document-notice:'.strtolower($id), config()->string('app.key')), 0, 40);
    }
}
