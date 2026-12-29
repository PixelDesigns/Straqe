<?php

declare(strict_types=1);

namespace App\Documents\Providers;

use App\Content\Conditions\Guards;
use App\Content\Conditions\Visitor;
use App\Content\Embeds\Embeds;
use App\Content\Entries\EntryExtensions;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaFolders;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Content\Views\TypeViews;
use App\Core\Backup\BackupFolders;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Models\User;
use App\Core\Modules\Modules;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\PersonalData;
use App\Core\System\MaintenanceRan;
use App\Documents\DocumentAccess;
use App\Documents\DocumentChanged;
use App\Documents\DocumentExtensions;
use App\Documents\DocumentPanel;
use App\Documents\DocumentService;
use App\Documents\Expiry;
use App\Documents\Files\DocumentStorage;
use App\Documents\Models\Document;
use App\Documents\Readers;
use App\Documents\Shop\ShopDocuments;
use App\Documents\Stats;
use App\Documents\Storefront\DocumentEmbed;
use App\Documents\Storefront\DocumentPages;
use App\Documents\Storefront\DocumentView;
use App\Documents\Storefront\Shelf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * The document library (M18, docs/DOCUMENTS.md): documents with releases,
 * a file in every language and an address that always gives the current one.
 */
class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
        $this->app->singleton(DocumentAccess::class);
        $this->app->singleton(Shelf::class);
        $this->app->singleton(DocumentExtensions::class);
        $this->callAfterResolving(BackupFolders::class, fn (BackupFolders $folders) => $folders->add(DocumentStorage::FOLDER, DocumentStorage::root(), DocumentStorage::EXTENSIONS));
    }

    public function boot(EntryExtensions $extensions): void
    {
        $access = fn (): DocumentAccess => $this->app->make(DocumentAccess::class);
        $rule = fn (Entry $entry): ?Document => Document::query()->find(DocumentService::idOf($entry));

        // Only for some: out of every list, and its page is drawn for each visitor.
        $this->app->make(Guards::class)->add(
            DocumentService::TYPE,
            fn (Entry $entry): bool => ($rule($entry)->access ?? DocumentAccess::ALL) !== DocumentAccess::ALL,
            fn (Entry $entry, Visitor $visitor): bool => ($document = $rule($entry)) === null || $access()->admits($document, $visitor->request()),
        );

        $this->app->make(TypeViews::class)->add(DocumentService::TYPE, fn (): DocumentView => $this->app->make(DocumentView::class));
        $this->app->make(ModulePages::class)->add(DocumentPages::PATH, fn (Request $request, string $rest): ModulePage|Response|null => $this->app->make(DocumentPages::class)->show($request, $rest));

        foreach ([DocumentEmbed::LIST, DocumentEmbed::ONE] as $kind) {
            $this->app->make(Embeds::class)->add($kind, $this->app->make(DocumentEmbed::class, ['kind' => $kind]));
        }

        $extensions->addEditorPanel('document', fn (ContentType $type, Entry $entry, User $user): ?array => $type->key === DocumentService::TYPE && $user->can('update', $entry)
            ? $this->app->make(DocumentPanel::class)->data($entry)
            : null);
        $extensions->addListColumns(
            DocumentService::TYPE,
            ['document_version' => 'documents.columns.version', 'document_access' => 'documents.columns.access', 'document_until' => 'documents.columns.until', 'document_downloads' => 'documents.columns.downloads'],
            fn (array $entries): array => $this->app->make(DocumentPanel::class)->columns($entries),
        );

        Event::listen(fn (DocumentChanged $event) => $this->app->make(Shelf::class)->forget());
        Event::listen(function (MaintenanceRan $event): void {
            $this->app->make(Stats::class)->purge();
            $this->app->make(Expiry::class)->check();
        });
        $this->app->make(DashboardCards::class)->register('documents', 'entries.'.DocumentService::TYPE.'.view', 45, fn (): ?DashboardCard => $this->app->make(Expiry::class)->card());
        // How long a confirmation is a proof is up to the site: it keeps them until it says otherwise.
        $this->app->make(PersonalData::class)->register('documents', fn (): Readers => $this->app->make(Readers::class));
        Entry::deleted(function (Entry $entry): void {
            if ($entry->type === DocumentService::TYPE) {
                $this->app->make(DocumentService::class)->forget($entry);
            }
        });

        $this->app->make(Navigation::class)->register('content', 'document_bulk', 'documents.bulk', 'archive', 'entries.'.DocumentService::TYPE.'.create', 991, section: 'type.'.DocumentService::TYPE);
        Route::bind('document', fn (string $id): Entry => Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', DocumentService::TYPE)->findOrFail($id));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/documents.php'));
        }

        // Before the shop's own pages are drawn, and only while the shop is on.
        if ($this->app->make(Modules::class)->isEnabled('shop')) {
            $this->app->make(ShopDocuments::class)->boot();
        }
    }
}
