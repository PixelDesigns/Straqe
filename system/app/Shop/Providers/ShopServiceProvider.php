<?php

declare(strict_types=1);

namespace App\Shop\Providers;

use App\Content\Embeds\Embeds;
use App\Content\Entries\CollectionRules;
use App\Content\Entries\EntryExtensions;
use App\Content\Events\EntryDuplicated;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaFolders;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Content\Views\TypeViews;
use App\Core\Access\CapabilityRegistry;
use App\Core\Access\Person;
use App\Core\Access\SignedIn;
use App\Core\Backup\BackupFolders;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Models\User;
use App\Core\Navigation\Navigation;
use App\Core\Payments\Gateways;
use App\Core\Payments\Payments;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\Settings\SettingsChanged;
use App\Core\System\MaintenanceRan;
use App\Core\System\MinutePassed;
use App\Core\System\Value;
use App\Shop\Cart\CartService;
use App\Shop\Cart\Reminders;
use App\Shop\Custom\CustomData;
use App\Shop\Custom\Upload;
use App\Shop\Customers\CustomerData;
use App\Shop\Customers\CustomerService;
use App\Shop\Downloads\Downloads;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Import\ProductImport;
use App\Shop\Import\ShopImport;
use App\Shop\Invoicing\Invoicers;
use App\Shop\Invoicing\Invoices;
use App\Shop\Invoicing\InvoicingSettings;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderChanged;
use App\Shop\Orders\OrderData;
use App\Shop\Orders\OrderPayments;
use App\Shop\Orders\OrdersCard;
use App\Shop\Products\ProductForm;
use App\Shop\Products\ProductService;
use App\Shop\Reviews\Invitations;
use App\Shop\Reviews\ReviewData;
use App\Shop\Reviews\ReviewEmbed;
use App\Shop\Reviews\ReviewPages;
use App\Shop\Reviews\ReviewPhotos;
use App\Shop\Reviews\ReviewService;
use App\Shop\Shipping\Couriers\Couriers;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\Parcels;
use App\Shop\Shipping\PickupPoints;
use App\Shop\ShopSettings;
use App\Shop\Storefront\AccountPages;
use App\Shop\Storefront\CartEmbed;
use App\Shop\Storefront\Offers;
use App\Shop\Storefront\ProductView;
use App\Shop\Storefront\ShopPageEmbed;
use App\Shop\Storefront\ShopPages;
use App\Shop\Storefront\WithdrawalEmbed;
use App\Shop\Storefront\WithdrawalPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/** The Shop module (M15, docs/WEBSHOP.md). Off until it is switched on. */
class ShopServiceProvider extends ServiceProvider
{
    public const string ORDERS = 'shop.orders';

    public const string PRODUCTS = 'shop.products';

    public const string SETTINGS = 'shop.settings';

    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
        // What customers uploaded for products made to order (M15.9).
        $this->callAfterResolving(BackupFolders::class, fn (BackupFolders $folders) => $folders->add(CustomData::FOLDER, storage_path('app/private/'.CustomData::FOLDER), [...array_keys(CustomData::FILE_TYPES), 'jpeg']));
        $this->callAfterResolving(BackupFolders::class, fn (BackupFolders $folders) => $folders->add(ReviewPhotos::FOLDER, ReviewPhotos::folder(), ReviewPhotos::EXTENSIONS));
    }

    public function boot(EntryExtensions $extensions, Settings $settings, CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        ShopSettings::define($settings);
        $capabilities->register('shop', [self::ORDERS, self::PRODUCTS, self::SETTINGS]);
        // Orders, products (the type's "menu"), categories, settings.
        $navigation->section('shop', 'content', 'shop', 'shopping-bag', 35);
        $navigation->register('content', 'orders', 'shop.orders.index', 'package', self::ORDERS, 10, section: 'shop');
        $navigation->register('content', 'customers', 'shop.customers.index', 'users', self::ORDERS, 15, section: 'shop');
        $navigation->register('content', 'withdrawals', 'shop.withdrawals.index', 'package', self::ORDERS, 20, section: 'shop');
        $navigation->register('content', 'reviews', 'shop.reviews.index', 'star', self::PRODUCTS, 955, section: 'shop');
        $navigation->register('content', 'coupons', 'shop.coupons.index', 'badge-percent', self::PRODUCTS, 960, section: 'shop');
        $navigation->register('content', 'shop_import', 'shop.import.index', 'file-up', self::PRODUCTS, 970, section: 'shop');
        $navigation->register('content', 'shop_invoicing', 'shop.invoicing', 'settings', self::SETTINGS, 985, section: 'shop');
        $navigation->register('content', 'shop_couriers', 'shop.couriers', 'package', self::SETTINGS, 982, section: 'shop');
        $navigation->register('content', 'shop_pages', 'shop.pages', 'file-text', self::SETTINGS, 975, section: 'shop');
        $navigation->register('content', 'shop_checkout', 'shop.checkout', 'settings', self::SETTINGS, 980, section: 'shop');
        $navigation->register('content', 'shop_settings', 'shop.settings', 'settings', self::SETTINGS, 990, section: 'shop');

        // The visitor's side of buying (M15.3).
        $pages = fn (): ShopPages => $this->app->make(ShopPages::class);
        $module = $this->app->make(ModulePages::class);
        $module->add(ShopPages::CART, fn (Request $request, string $rest): ModulePage|RedirectResponse|null => $pages()->cart($request, $rest));
        $module->add(ShopPages::CHECKOUT, fn (Request $request, string $rest): ModulePage|Response|null => $pages()->checkout($request, $rest));
        $module->add(ShopPages::ORDER, fn (Request $request, string $rest): ModulePage|Response|null => $pages()->order($request, $rest));
        $module->add(AccountPages::PATH, fn (Request $request, string $rest): ModulePage|Response|null => $this->app->make(AccountPages::class)->show($request, $rest));
        $module->add(ShopPages::DOWNLOAD, fn (Request $request, string $rest): ModulePage|Response|null => $pages()->download($request, $rest));
        $module->add(WithdrawalPage::PATH, fn (Request $request, string $rest): ModulePage|RedirectResponse|null => $this->app->make(WithdrawalPage::class)->show($request, $rest));
        $embeds = $this->app->make(Embeds::class);
        $embeds->add(CartEmbed::KIND, $this->app->make(CartEmbed::class));
        $embeds->add(WithdrawalEmbed::KIND, $this->app->make(WithdrawalEmbed::class));
        // The reviews of the products: under their pages, or where a template puts them.
        $module->add(ReviewPages::PATH, fn (Request $request, string $rest): ModulePage|Response|null => $this->app->make(ReviewPages::class)->show($request, $rest));
        $embeds->add(ReviewEmbed::KIND, $this->app->make(ReviewEmbed::class));
        $embeds->appendTo(ProductService::TYPE, ReviewEmbed::KIND);
        $extra = $this->app->make(ShopExtensions::class);
        $extra->addOrderSection(fn (Order $order): string => $this->app->make(ReviewPages::class)->orderSection($order));
        $extra->addConsent('reviews', fn (): ?string => $this->app->make(Invitations::class)->ask(), fn (Order $order) => $this->app->make(Invitations::class)->agree($order));
        // Each page of the shop in a builder template.
        $embeds->add(ShopPageEmbed::KIND, $this->app->make(ShopPageEmbed::class));
        $this->callAfterResolving(CollectionRules::class, fn (CollectionRules $rules) => $rules->addLegalPages('shop.terms_page', 'shop.privacy_page'));
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(function (): array {
            $shop = $this->app->make(ShopSettings::class);
            $payments = $shop->payments();
            $invoicer = Value::string(data_get($this->app->make(Settings::class)->get('shop.invoicing'), 'provider'));
            $carriers = array_values(array_unique(array_filter(array_map(fn (array $method): string => $method['enabled'] && in_array($method['kind'], PickupPoints::CARRIERS, true) ? $method['kind'] : '', $shop->shipping()))));
            // Those the shop's own parcels go with.
            $carriers = array_values(array_unique([...$carriers, ...$this->app->make(Couriers::class)->ready()]));

            return [
                Disclosures::item('storage', 'cart', 'cms_cart, cms_cart_count', 'action'),
                Disclosures::item('storage', 'customer', 'cms_customer', 'action'),
                ...array_map(fn (string $key): array => Disclosures::item('service', 'payment', ucfirst($key), 'contract'), array_values(array_filter(array_keys(Gateways::ALL), fn (string $key): bool => ($payments[$key]['enabled'] ?? false) === true))),
                ...(isset(Invoicers::ALL[$invoicer]) ? [Disclosures::item('service', 'invoice', $invoicer === 'szamlazz' ? 'Számlázz.hu' : 'Billingo', 'contract')] : []),
                ...array_map(fn (string $carrier): array => Disclosures::item('service', 'pickup', PickupPoints::NAMES[$carrier], in_array($carrier, PickupPoints::SEARCHED, true) ? 'contract' : 'action'), $carriers),
            ];
        }));
        // A customer signed in at the shop, for the display conditions (D-166).
        $this->callAfterResolving(SignedIn::class, fn (SignedIn $signedIn) => $signedIn->register(
            'customer',
            fn (Request $request): bool => $this->app->make(CustomerService::class)->current($request) !== null,
            function (Request $request): ?Person {
                $customer = $this->app->make(CustomerService::class)->current($request);

                return $customer === null ? null : new Person('customer', $customer->id, $customer->name, $customer->email);
            },
            fn (): string => $this->app->make(PublicUrls::class)->to('/'.AccountPages::PATH),
        ));
        $this->callAfterResolving(Payments::class, fn (Payments $payments) => $payments->register(OrderPayments::TYPE, fn (): OrderPayments => $this->app->make(OrderPayments::class)));
        $this->app->make(PersonalData::class)->register('orders', fn (): OrderData => $this->app->make(OrderData::class));
        $this->app->make(PersonalData::class)->register('customers', fn (): CustomerData => $this->app->make(CustomerData::class), months: 36);
        $this->app->make(PersonalData::class)->register('reviews', fn (): ReviewData => $this->app->make(ReviewData::class));
        Event::listen(function (MaintenanceRan $event): void {
            $this->app->make(ReviewService::class)->forgetSpam();
            $this->app->make(CartService::class)->purge();
            $this->app->make(PickupPoints::class)->refreshAll();
            $this->app->make(CustomerService::class)->purge();
            $this->app->make(OrderData::class)->expire();
            $this->app->make(CustomData::class)->purge();
            $this->app->make(Parcels::class)->purge();
            ProductImport::purge();
        });
        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('orders', self::ORDERS, 10, fn (): DashboardCard => $this->app->make(OrdersCard::class)->card()));
        InvoicingSettings::define($settings);
        PickupPoints::define($settings);
        CourierSettings::define($settings);
        Event::listen(function (OrderChanged $event): void {
            $this->app->make(Downloads::class)->changed($event);
            $this->app->make(Invoices::class)->changed($event);
            $this->app->make(Invitations::class)->changed($event->order);
        });
        Event::listen(function (MinutePassed $event): void {
            $this->app->make(OrderPayments::class)->sweep();
            $this->app->make(ProductService::class)->turnSales();
            $this->app->make(Reminders::class)->send();
            $this->app->make(Invitations::class)->send();
        });

        // Price, stock and variants in the editor, saved together with the texts.
        $extensions->addEditorPanel('product', fn (ContentType $type, Entry $entry, User $user): ?array => $type->key === ProductService::TYPE && $user->hasCapability(self::PRODUCTS)
            ? $this->app->make(ProductForm::class)->data($entry)
            : null);
        $extensions->addListColumns(
            ProductService::TYPE,
            ['shop_price' => 'shop.columns.price', 'shop_stock' => 'shop.columns.stock', 'shop_sku' => 'shop.columns.sku'],
            fn (array $entries): array => $this->app->make(ProductForm::class)->columns($entries),
        );
        $extensions->addMediaReferences(fn (Entry $entry): array => $entry->type === ProductService::TYPE
            ? ['variants' => ProductService::pictures(ProductService::of($entry)), 'downloads' => array_column(ProductService::of($entry)->downloads ?? [], 'media')]
            : []);

        // The public side (M15.2): the builder's elements, the built-in looks, search engines, the API.
        $this->app->singleton(Offers::class);
        $this->app->make(TypeViews::class)->add(ProductService::TYPE, fn (): ProductView => $this->app->make(ProductView::class));
        // The names of the options are looked up by language.
        Event::listen(function (SettingsChanged $event): void {
            if (array_intersect(['languages.others', 'site.locale'], $event->keys) !== []) {
                $this->app->make(ProductService::class)->indexAll();
            }
        });

        Event::listen(function (EntryDuplicated $event): void {
            if ($event->copy->type === ProductService::TYPE) {
                $this->app->make(ProductService::class)->duplicate($event->source, $event->copy);
            }
        });
        Entry::deleted(function (Entry $entry): void {
            if ($entry->type === ProductService::TYPE) {
                $this->app->make(ProductService::class)->forget($entry);
            }
        });

        Route::bind('upload', fn (string $id): Upload => Upload::query()->findOrFail($id));
        Route::bind('import', fn (string $id): ShopImport => ShopImport::query()->findOrFail($id));
        Route::bind('product', fn (string $id): Entry => Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', ProductService::TYPE)->findOrFail($id));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/shop.php'));
        }
    }
}
