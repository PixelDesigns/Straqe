<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\System\Value;
use App\Documents\DocumentService;
use App\Documents\Models\Document;
use App\Documents\Shop\Models\DocumentProduct;
use App\Documents\Storefront\DocumentPages;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use Illuminate\Support\Str;

/** Ties documents to products, and shows it on both sides of the admin. */
final readonly class ProductLinks
{
    /** The page of a product's documents, for a QR code: "/dokumentum/termek/{id}". */
    public const string PATH = 'termek';

    public function __construct(private ProductDocuments $products, private Locales $locales, private PublicUrls $urls) {}

    public function add(string $documentId, string $target, string $targetId, bool $excluded): void
    {
        Document::query()->insertOrIgnore(['id' => $documentId, 'created_at' => now(), 'updated_at' => now()]);
        // Two editors at the same time make one row.
        DocumentProduct::query()->upsert([['id' => strtolower((string) Str::ulid()), 'document_id' => $documentId, 'target' => $target, 'target_id' => $targetId, 'excluded' => $excluded]], ['document_id', 'target', 'target_id'], ['excluded']);
        event(new PublicContentChanged);
    }

    public function remove(DocumentProduct $link): void
    {
        $link->delete();
        event(new PublicContentChanged);
    }

    public function exists(string $target, string $id): bool
    {
        return match ($target) {
            DocumentProduct::PRODUCT => Entry::query()->where('type', ProductService::TYPE)->where('translation_group', $id)->exists(),
            DocumentProduct::VARIANT => Variant::query()->whereKey($id)->exists(),
            DocumentProduct::CATEGORY => Term::query()->where('taxonomy', 'product_category')->where('translation_group', $id)->exists(),
            default => false,
        };
    }

    /** @return array<string, mixed> for the editor of a document */
    public function ofDocument(Entry $document): array
    {
        $id = DocumentService::idOf($document);
        $links = DocumentProduct::query()->where('document_id', $id)->get();

        return ['entry' => $document->id, 'links' => $this->rows(array_values($links->all())), 'categories' => $this->categories()];
    }

    /** @return array<string, mixed> for the editor of a product */
    public function ofProduct(Entry $product): array
    {
        $group = $product->translation_group;
        $found = $this->products->of([$group])[$group];
        $own = DocumentProduct::query()->where(fn ($some) => $some->where(fn ($q) => $q->where('target', DocumentProduct::PRODUCT)->where('target_id', $group))
            ->orWhere(fn ($q) => $q->where('target', DocumentProduct::VARIANT)->whereIn('target_id', $this->variants($group))))->get();
        $ids = array_values(array_unique(Value::strings([...array_keys($found), ...$own->pluck('document_id')->all()])));
        $titles = $this->titles(DocumentService::TYPE, $ids);
        $rows = [];

        foreach ($ids as $id) {
            $link = $own->where('document_id', $id)->firstWhere('target', DocumentProduct::PRODUCT);
            $rows[] = ['id' => $id, 'title' => $titles[Value::string($id)]['title'] ?? '–', 'url' => $titles[Value::string($id)]['url'] ?? null, 'link' => $link?->id, 'excluded' => $link->excluded ?? false, 'from_category' => $link === null && ($found[Value::string($id)] ?? null) === [], 'only_variants' => ($found[Value::string($id)] ?? []) !== []];
        }

        usort($rows, fn (array $a, array $b): int => $a['title'] <=> $b['title']);

        return ['entry' => $product->id, 'documents' => $rows, 'address' => $this->address($group)];
    }

    /** The permanent address of a product's documents. */
    public function address(string $group): string
    {
        return SiteUrl::to($this->urls->to('/'.DocumentPages::PATH.'/'.self::PATH.'/'.$group, $this->locales->default()));
    }

    /**
     * The product a file is about, by a code in its name; the longest one wins ("KP-120" before "KP-1").
     *
     * @return array{id: string, title: string}|null
     */
    public function byName(string $name): ?array
    {
        $flat = self::flat($name);
        $best = null;

        foreach (Variant::query()->whereNotNull('sku')->where('sku', '!=', '')->with('product:id,translation_group')->select(['id', 'sku', 'product_id'])->lazyById(1000) as $variant) {
            $sku = self::flat((string) $variant->sku);

            // Two or three signs are in everything.
            if (strlen($sku) >= 4 && str_contains($flat, $sku) && strlen($sku) > strlen($best['sku'] ?? '')) {
                $best = ['sku' => $sku, 'id' => $variant->product->translation_group];
            }
        }

        $title = $best === null ? null : ($this->titles(ProductService::TYPE, [$best['id']])[$best['id']]['title'] ?? null);

        return $best === null || $title === null ? null : ['id' => $best['id'], 'title' => $title];
    }

    /**
     * @param  list<DocumentProduct>  $links
     * @return list<array<string, mixed>>
     */
    private function rows(array $links): array
    {
        $of = fn (string $target): array => array_values(array_map(fn (DocumentProduct $one): string => $one->target_id, array_filter($links, fn (DocumentProduct $one): bool => $one->target === $target)));
        $variants = Variant::query()->with('product')->whereKey($of(DocumentProduct::VARIANT))->get()->keyBy('id');
        $products = $this->titles(ProductService::TYPE, array_values([...$of(DocumentProduct::PRODUCT), ...$variants->map(fn (Variant $one): string => $one->product->translation_group)->all()]));
        $names = $this->products->variantNames(array_values($variants->map(fn (Variant $one): string => $one->id)->all()), $this->locales->default(), $this->locales->default());
        $categories = array_column($this->categories(), 'name', 'id');
        $rows = [];

        foreach ($links as $link) {
            $title = match ($link->target) {
                DocumentProduct::PRODUCT => $products[$link->target_id]['title'] ?? null,
                DocumentProduct::VARIANT => isset($variants[$link->target_id]) ? ($products[$variants[$link->target_id]->product->translation_group]['title'] ?? '').' – '.($names[$link->target_id] ?? '') : null,
                default => $categories[$link->target_id] ?? null,
            };

            // Of something deleted meanwhile: it ties to nothing.
            if ($title !== null) {
                $rows[] = ['id' => $link->id, 'target' => $link->target, 'title' => $title, 'excluded' => $link->excluded,
                    'variants' => $link->target === DocumentProduct::PRODUCT ? $this->variantsOf($link->target_id) : []];
            }
        }

        return $rows;
    }

    /** @return list<array{id: string, name: string}> */
    private function variantsOf(string $group): array
    {
        $ids = $this->variants($group);
        $names = count($ids) < 2 ? [] : $this->products->variantNames($ids, $this->locales->default(), $this->locales->default());

        return array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), array_values($names));
    }

    /** @return list<string> */
    private function variants(string $group): array
    {
        return array_values(Variant::query()->whereHas('product', fn ($product) => $product->where('translation_group', $group))->orderBy('position')->get()->map(fn (Variant $one): string => $one->id)->all());
    }

    /** @return list<array{id: string, name: string}> */
    public function categories(): array
    {
        return array_values(Term::query()->where('taxonomy', 'product_category')->where('locale', $this->locales->default())->orderBy('name')->get()->map(fn (Term $term): array => ['id' => $term->translation_group, 'name' => $term->name])->all());
    }

    /**
     * The names of things by their group, in the site's language when there is.
     *
     * @param  list<string>  $groups
     * @return array<string, array{title: string, url: string, live: bool}>
     */
    public function titles(string $type, array $groups): array
    {
        $titles = [];

        foreach (Entry::query()->where('type', $type)->whereIn('translation_group', $groups)->whereNot('status', EntryStatus::Trash)->get(['id', 'type', 'title', 'locale', 'status', 'translation_group']) as $entry) {
            if (! isset($titles[$entry->translation_group]) || $entry->locale === $this->locales->default()) {
                $titles[$entry->translation_group] = ['title' => $entry->title, 'url' => route('content.edit', [$type, $entry->id], false), 'live' => $entry->status === EntryStatus::Published];
            }
        }

        return $titles;
    }

    private static function flat(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower(Str::ascii($text)));
    }
}
