<?php

declare(strict_types=1);

namespace App\Builder\Providers;

use App\Builder\Blocks\BlockText;
use App\Builder\Blocks\BuilderSections;
use App\Builder\Blocks\TextBlocks;
use App\Builder\Design\DesignSystem;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Media\YoutubeLists;
use App\Builder\Rendering\TemplateEngine;
use App\Builder\Rendering\TemplateRenderer;
use App\Builder\Styles\StyleCatalog;
use App\Builder\Templates\TemplateChoice;
use App\Content\Entries\EntryExtensions;
use App\Content\Fields\TextElements;
use App\Content\Menus\MenuPanels;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Replace\ReplaceTargets;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaFolders;
use App\Core\Access\CapabilityRegistry;
use App\Core\Install\SiteInstalled;
use App\Core\Models\User;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\Disclosures;
use App\Core\Settings\Settings;
use App\Core\System\Layout;
use App\Core\System\MinutePassed;
use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** The builder module (docs/BUILDER.md). Switched off, it has no routes and no button. */
class BuilderServiceProvider extends ServiceProvider
{
    /** Editing the content of a builder page: texts, images, the sections allowed for clients. */
    public const string CONTENT = 'builder.content';

    public function register(): void
    {
        $this->app->singleton(ElementRegistry::class, function (): ElementRegistry {
            $site = config()->string('cms.site_path');

            return new ElementRegistry(
                resource_path('builder/elements'),
                Layout::path($site).'/components',
                $this->app->make(TemplateRenderer::class),
            );
        });
        $this->app->singleton(StyleCatalog::class, fn (): StyleCatalog => new StyleCatalog(resource_path('builder/config.json')));
        $this->app->singleton(TemplateRenderer::class, TemplateEngine::class);

        // Global sections, section templates, headers, footers: entries of their own.
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
    }

    public function boot(EntryExtensions $extensions, Settings $settings, Navigation $navigation, CapabilityRegistry $capabilities): void
    {
        // A popup remembers in the browser when it was closed (Disclosures).
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(fn (): array => [Disclosures::item('storage', 'popup', 'cms-popup-*')]));
        $settings->define(DesignSystem::SETTING);
        // The videos of the YouTube lists on the pages: one list a minute, each every few hours.
        $settings->define(YoutubeLists::SETTING, [], autoload: false);
        Event::listen(MinutePassed::class, fn () => $this->app->make(YoutubeLists::class)->refreshDue());
        // A new site starts with the system's own fonts.
        Event::listen(SiteInstalled::class, fn () => $this->app->make(DesignSystem::class)->startNewSite());
        // Clients edit the content of builder pages; the rest stays with developer.builder.
        $capabilities->register('builder', [self::CONTENT]);
        // The words of the builder content in search and replace (M13.2).
        $this->callAfterResolving(ReplaceTargets::class, fn (ReplaceTargets $targets) => $targets->add('blocks', fn (Entry $entry, Closure $visit) => $this->app->make(BlockText::class)->walk($entry, $visit)));
        // The elements a written text can hold (D-175).
        $this->app->make(TextElements::class)->use($this->app->make(TextBlocks::class));
        // A global section can drop down under a menu item (D-174).
        $this->app->make(MenuPanels::class)->offer(fn (): array => array_values(Entry::query()->where('type', BuilderSections::GLOBAL)->whereNot('status', EntryStatus::Trash)->orderBy('title')->get(['id', 'title'])
            ->map(fn (Entry $entry): array => ['id' => $entry->id, 'title' => $entry->title, 'url' => Gate::allows('developer.builder') ? route('builder.edit', [BuilderSections::GLOBAL, $entry->id], absolute: false) : null])->all()));
        $navigation->register('design', 'design', 'builder.design', 'palette', 'developer.builder', 125);
        $navigation->section('templates', 'design', 'templates', 'layout-template', 127);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/builder.php'));
        }

        $extensions->addEditorAction(fn (ContentType $type, Entry $entry, User $user): ?array => $type->supports('builder') && $user->hasCapability(self::CONTENT)
            ? ['label' => __('builder.open'), 'help' => __('builder.open_help'), 'url' => route('builder.edit', [$type->key, $entry->id], false), 'icon' => 'layout-template']
            : null);
        $extensions->addListAction(fn (ContentType $type, Entry $entry, User $user): ?array => $type->supports('builder') && $user->hasCapability(self::CONTENT)
            ? ['label' => __('builder.edit'), 'url' => route('builder.edit', [$type->key, $entry->id], false), 'icon' => 'layout-template']
            : null);
        $extensions->addEditorPanel('template', fn (ContentType $type, Entry $entry, User $user): ?array => $user->hasCapability(self::CONTENT)
            ? $this->app->make(TemplateChoice::class)->data($type, $entry)
            : null);
    }
}
