<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\PublicUrls;
use App\Documents\CurrentFiles;
use App\Documents\DocumentAccess;
use App\Documents\Files\FileLanguages;
use App\Documents\Models\Document;
use App\Documents\Models\DocumentFile;
use App\Documents\Storefront\DocumentMarkup;
use App\Documents\Storefront\DocumentPages;
use App\Shop\Customers\Customer;
use App\Shop\Orders\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The documents of an order: written down with the release they had when it
 * was placed, so it can be told later what the customer was given.
 */
final readonly class OrderDocuments
{
    /** "/dokumentum/rendeles/{order}/{file}" */
    public const string PATH = 'rendeles';

    public function __construct(private ProductDocuments $products, private Buyers $buyers, private DocumentMarkup $markup, private PublicUrls $urls) {}

    public function record(Order $order): void
    {
        $documents = Document::query()->whereKey($this->products->ofVariants(self::variants($order)))->whereNotNull('current_release_id')->get();
        $order->getConnection()->table('document_orders')->insertOrIgnore($documents->map(fn (Document $one): array => [
            'id' => strtolower((string) Str::ulid()), 'order_id' => $order->id, 'document_id' => $one->id, 'release_id' => $one->current_release_id, 'created_at' => now(),
        ])->all());
    }

    /** @return list<string> */
    public static function variants(Order $order): array
    {
        return array_values(array_filter($order->lines->pluck('variant_id')->all(), is_string(...)));
    }

    /** On the page of the order. */
    public function section(Order $order, string $carry): string
    {
        $rows = '';

        foreach ($this->files($order) as [$title, $current, $then]) {
            $rows .= '<li>'.self::e($title).': '.$this->links($order, $current, $carry)
                // Another release was the good one when they bought it.
                .($then === null || $then->release?->id === $current->release?->id ? '' : '<br><span class="shop-vat">'.self::e((string) __('documents_public.shop.then', ['version' => $then->release?->version()])).': '.$this->links($order, $then, $carry).'</span>').'</li>';
        }

        return $rows === '' ? '' : '<div class="shop-box" style="margin-bottom:1.5rem"><h2>'.self::e((string) __('documents_public.shop.title')).'</h2><ul class="shop-invoices">'.$rows.'</ul></div>';
    }

    /** One of these files, for whoever has the page of the order open. */
    public function file(Request $request, string $rest, DocumentPages $pages): ?Response
    {
        if (preg_match('/^([A-Za-z0-9]{40})\/([0-9a-z]{26})$/', $rest, $match) !== 1) {
            return null;
        }

        $order = $this->buyers->order($match[1], $request);

        foreach ($order === null ? [] : $this->files($order) as [, $current, $then]) {
            foreach ([...array_values($current->files), ...array_values($then->files ?? [])] as $one) {
                if ($one['file']->id === $match[2]) {
                    return $pages->send($one['file'], $request, false);
                }
            }
        }

        return null;
    }

    /** The page of the customer's account. */
    public function account(Customer $customer, Request $request): string
    {
        $entries = $this->markup->shelf()->byDocuments($this->buyers->documentsOf($customer->id, $request), $request);

        return $entries === [] ? '<p>'.self::e((string) __('documents_public.shop.none')).'</p>'
            : '<style>'.DocumentMarkup::css().'</style><div class="b-documents" data-cms-documents data-layout="list"><ul class="b-doc-list" role="list">'.$this->markup->lines([], ...$entries).'</ul></div>';
    }

    /** @return list<array{string, CurrentFiles, CurrentFiles|null}> the title, what is current, and what was when it was ordered */
    private function files(Order $order): array
    {
        $recorded = DB::table('document_orders')->where('order_id', $order->id)->pluck('release_id', 'document_id')->all();
        $ids = array_values(array_unique([...array_keys($recorded), ...$this->products->ofVariants(self::variants($order))]));
        $isBought = $order->isBought();
        $rows = [];

        // Those for named people, or for the staff, are not opened by an order.
        $documents = Document::query()->whereKey($ids)->whereIn('access', $isBought ? [DocumentAccess::ALL, DocumentAccess::SIGNED_IN, Buyers::ACCESS] : [DocumentAccess::ALL])->with(['releases' => fn ($releases) => $releases->with('files')])->get();

        foreach ($documents as $document) {
            $page = DocumentAccess::page($document->id, $order->locale);
            $current = CurrentFiles::of($document->releases, $document->current_release_id);

            if ($page !== null && $current->files !== []) {
                $then = $recorded[$document->id] ?? null;
                $rows[] = [$page->title, $current, is_string($then) ? CurrentFiles::of($document->releases, $then) : null];
            }
        }

        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $rows;
    }

    private function links(Order $order, CurrentFiles $files, string $carry): string
    {
        return implode(', ', array_map(fn (array $one): string => $this->link($order, $one['file'], $carry), array_values($files->files)));
    }

    private function link(Order $order, DocumentFile $file, string $carry): string
    {
        return '<a href="'.self::e($this->urls->to('/'.DocumentPages::PATH.'/'.self::PATH."/{$order->token}/{$file->id}", $order->locale).$carry).'" download>'.self::e(FileLanguages::name($file->language).' ('.DocumentMarkup::kind($file).')').'</a>';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
