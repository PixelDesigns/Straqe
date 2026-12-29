<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\EmbedSource;
use App\Content\Embeds\PreviewableEmbed;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Documents\DocumentExtensions;
use App\Documents\DocumentService;
use Illuminate\Http\Request;

/** What the pages can show: a list of the documents, or one of them. */
final readonly class DocumentEmbed implements EmbedSource, PreviewableEmbed
{
    public const string LIST = 'documents';

    public const string ONE = 'document';

    /** Those of the product whose page it is. */
    public const string PRODUCT = 'product-page';

    /** Documents offered in the builder: the latest changed ones. */
    private const int OFFERED = 100;

    public function __construct(private string $kind, private DocumentMarkup $markup, private Locales $locales, private Embeds $embeds, private DocumentExtensions $more) {}

    public function options(): array
    {
        if ($this->kind === self::ONE) {
            return array_values(Entry::query()->where('type', DocumentService::TYPE)->where('locale', $this->locales->current())->where('status', EntryStatus::Published)->open()
                ->latest('updated_at')->limit(self::OFFERED)->get(['id', 'title'])->map(fn (Entry $entry): array => ['id' => $entry->id, 'name' => $entry->title])->all());
        }

        $options = [['id' => 'all', 'name' => (string) __('documents.lists.all')]];

        if ($this->more->hasProducts()) {
            $options[] = ['id' => self::PRODUCT, 'name' => (string) __('documents.lists.product')];
        }

        foreach (['category' => 'document_category', 'type' => 'document_type'] as $scope => $taxonomy) {
            foreach (Term::query()->where('taxonomy', $taxonomy)->where('locale', $this->locales->current())->orderBy('name')->limit(40)->get(['id', 'name']) as $term) {
                $options[] = ['id' => "{$scope}-{$term->id}", 'name' => __("documents.lists.{$scope}").': '.$term->name];
            }
        }

        return $options;
    }

    public function render(string $id): string
    {
        if ($this->kind === self::LIST && $id === self::PRODUCT) {
            $page = $this->embeds->entry() === null ? null : Entry::query()->find($this->embeds->entry());
            $page === null ?: $this->more->place($page->id);

            // On the page of anything else no product has this group: nothing is listed.
            return $page === null ? '' : $this->markup->library('product-'.$page->translation_group);
        }

        if ($this->kind === self::LIST) {
            return $this->markup->library($id);
        }

        $entry = Entry::query()->where('type', DocumentService::TYPE)->where('status', EntryStatus::Published)->open()->find($id);

        return $entry === null ? '' : $this->markup->single($entry);
    }

    /** The canvas knows no product: it shows how a list looks. */
    public function preview(string $id): string
    {
        return $id === self::PRODUCT ? $this->markup->library('all') : $this->render($id);
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, '', status: 404);
    }
}
