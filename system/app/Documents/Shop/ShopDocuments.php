<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\EmbedSource;
use App\Content\Entries\EntryExtensions;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Views\ModulePage;
use App\Core\Models\User;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\PersonalData;
use App\Documents\DocumentAccess;
use App\Documents\DocumentExtensions;
use App\Documents\DocumentService;
use App\Documents\Models\Document;
use App\Documents\Shop\Models\DocumentProduct;
use App\Documents\Storefront\DocumentMarkup;
use App\Documents\Storefront\DocumentPages;
use App\Shop\Customers\Customer;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderPlaced;
use App\Shop\Products\ProductService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

/**
 * Joins the library to the shop. The one place of the system where two
 * modules meet: only while both are on, and only here (D-178).
 */
final readonly class ShopDocuments implements EmbedSource
{
    /** Under the page of a product. */
    public const string EMBED = 'product-documents';

    private const string CONSENT = 'documents';

    public function __construct(private Application $app) {}

    public function boot(): void
    {
        $more = $this->app->make(DocumentExtensions::class);
        $more->addScope('product', fn (string $id): array => $this->notes($id));
        $more->addPage(ProductLinks::PATH, fn (Request $request, string $rest): ?ModulePage => $this->page($rest));
        $more->addPage(OrderDocuments::PATH, fn (Request $request, string $rest) => $this->app->make(OrderDocuments::class)->file($request, $rest, $this->app->make(DocumentPages::class)));
        $more->addPage(Notices::PATH, fn (Request $request, string $rest) => $this->app->make(Notices::class)->page($request, $rest));
        $more->useProducts(
            fn (string $name): ?array => $this->app->make(ProductLinks::class)->byName($name),
            function (string $document, string $product): void {
                $links = $this->app->make(ProductLinks::class);
                ! $links->exists(DocumentProduct::PRODUCT, $product) ?: $links->add($document, DocumentProduct::PRODUCT, $product, false);
            },
        );

        $this->app->make(DocumentAccess::class)->register(Buyers::ACCESS, fn (Document $document, array $people, Request $request): bool => $this->app->make(Buyers::class)->admits($document, $people, $request));

        $shop = $this->app->make(ShopExtensions::class);
        $shop->addOrderSection(fn (Order $order, string $carry): string => $this->app->make(OrderDocuments::class)->section($order, $carry));
        $shop->addAccountPage('dokumentumok', fn (): string => (string) __('documents_public.title'), fn (Customer $customer): string => $this->app->make(OrderDocuments::class)->account($customer, request()));
        $shop->addConsent(self::CONSENT, fn (array $variants): ?string => $this->app->make(Notices::class)->ask($variants), fn (Order $order) => $this->app->make(Notices::class)->agree($order));
        Event::listen(fn (OrderPlaced $event) => $this->app->make(OrderDocuments::class)->record($event->order));

        $embeds = $this->app->make(Embeds::class);
        $embeds->add(self::EMBED, $this);
        $embeds->appendTo(ProductService::TYPE, self::EMBED);

        $extensions = $this->app->make(EntryExtensions::class);
        $extensions->addEditorPanel('document-products', fn (ContentType $type, Entry $entry, User $user): ?array => $type->key === DocumentService::TYPE && $user->can('update', $entry)
            ? $this->panel($entry) : null);
        $extensions->addEditorPanel(self::EMBED, fn (ContentType $type, Entry $entry, User $user): ?array => $type->key === ProductService::TYPE && $user->can('update', $entry) && $user->hasCapability('entries.'.DocumentService::TYPE.'.view')
            ? $this->app->make(ProductLinks::class)->ofProduct($entry) : null);

        $this->app->make(Navigation::class)->register('content', 'document_gaps', 'documents.gaps', 'archive', 'entries.'.DocumentService::TYPE.'.view', 992, section: 'type.'.DocumentService::TYPE);
        $this->app->make(PersonalData::class)->register('document_notices', fn (): Notices => $this->app->make(Notices::class), months: 36);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/documents-shop.php'));
        }
    }

    /** @return array<string, mixed> of the editor of a document */
    public function panel(Entry $document): array
    {
        return [...$this->app->make(ProductLinks::class)->ofDocument($document), 'waiting' => count($this->app->make(Notices::class)->waiting($this->app->make(DocumentService::class)->of($document)))];
    }

    public function options(): array
    {
        return [];
    }

    /** @param string $id of the page of the product */
    public function render(string $id): string
    {
        $entry = Entry::query()->where('type', ProductService::TYPE)->find($id);

        // Put into the page with an element already: not twice.
        if ($entry === null || $this->app->make(DocumentExtensions::class)->isPlaced($entry->id)) {
            return '';
        }

        $documents = array_keys($this->app->make(ProductDocuments::class)->of([$entry->translation_group])[$entry->translation_group]);
        $markup = $this->app->make(DocumentMarkup::class);
        $scope = 'product-'.$entry->translation_group;

        if ($documents === [] || ($markup->shelf()->listed($scope) === [] && ! $markup->shelf()->hasClosed($scope))) {
            return '';
        }

        // Only closed ones: the heading waits for somebody who may open them.
        $isEmpty = $markup->shelf()->listed($scope) === [] && $markup->shelf()->teasers($scope) === [];

        return '<style>'.DocumentMarkup::css().'</style><section class="b-doc-product" id="dokumentumok" data-cms-documents data-layout="list"'.($isEmpty ? ' data-wait hidden' : '').'><h2>'.htmlspecialchars((string) __('documents_public.title'), ENT_QUOTES, 'UTF-8').'</h2>'.$markup->library($scope).'</section>';
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, '', status: 404);
    }

    /** @return array<string, string> the documents of a product, with the variants one is only about */
    private function notes(string $product): array
    {
        $locales = $this->app->make(Locales::class);
        $products = $this->app->make(ProductDocuments::class);
        $found = $products->of([$product])[$product];
        $names = $products->variantNames(array_values(array_unique(array_merge([], ...array_values($found)))), $locales->current(), $locales->default());

        return array_map(fn (array $only): string => $only === [] ? '' : (string) __('documents_public.shop.only', ['variants' => implode(', ', array_intersect_key($names, array_flip($only)))]), $found);
    }

    /** The page behind the QR code of a product. */
    private function page(string $group): ?ModulePage
    {
        if (preg_match('/^[0-9a-z]{26}$/', $group) !== 1) {
            return null;
        }

        $locales = $this->app->make(Locales::class);
        $pages = Entry::query()->where('type', ProductService::TYPE)->where('translation_group', $group)->where('status', EntryStatus::Published)->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))->open()->get();
        $product = $pages->firstWhere('locale', $locales->current()) ?? $pages->first();

        if ($product === null) {
            return null;
        }

        $e = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = $this->app->make(PublicUrls::class)->entry($product);

        return new ModulePage($product->title, '<style>'.DocumentMarkup::css().'</style><div class="b-doc-page is-own" data-cms-documents data-layout="list"><h1>'.$e((string) __('documents_public.shop.of', ['product' => $product->title])).'</h1>'
            .($url === null ? '' : '<p><a href="'.$e($url).'">'.$e((string) __('documents_public.shop.product')).'</a></p>').$this->app->make(DocumentMarkup::class)->library('product-'.$group).'</div>');
    }
}
