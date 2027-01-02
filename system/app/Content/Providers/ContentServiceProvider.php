<?php

declare(strict_types=1);

namespace App\Content\Providers;

use App\Content\Conditions\Guards;
use App\Content\Embeds\Embeds;
use App\Content\Entries\CollectionRules;
use App\Content\Entries\EntryExtensions;
use App\Content\Entries\EntryService;
use App\Content\Fields\FieldSet;
use App\Content\Fields\FieldTypes;
use App\Content\Fields\MediaLibrary;
use App\Content\Fields\NoMediaLibrary;
use App\Content\Fields\TextElements;
use App\Content\ListPrefixes;
use App\Content\Locales;
use App\Content\Menus\MenuPanels;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Content\Replace\ReplaceTargets;
use App\Content\Schema\ContentType;
use App\Content\Schema\Schema;
use App\Content\Schema\SchemaFolders;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\SchemaValidator;
use App\Content\Schema\Taxonomy;
use App\Content\TableOfContents;
use App\Content\Views\ModulePages;
use App\Content\Views\TypeViews;
use App\Core\Access\CapabilityRegistry;
use App\Core\Backup\Restored;
use App\Core\Install\Installation;
use App\Core\Modules\ModuleOffers;
use App\Core\Modules\ModulesChanged;
use App\Core\Modules\ModuleState;
use App\Core\Navigation\Navigation;
use App\Core\Settings\Settings;
use App\Core\System\Check;
use App\Core\System\CheckStatus;
use App\Core\System\Layout;
use App\Core\System\MaintenanceRan;
use App\Core\System\SystemHealth;
use App\Core\System\Value;
use Closure;
use Illuminate\Routing\Route as CurrentRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ContentServiceProvider extends ServiceProvider
{
    private const array ENTRY_ACTIONS = ['view', 'create', 'edit', 'edit_others', 'publish', 'delete'];

    public function register(): void
    {
        $this->app->singleton(ReplaceTargets::class);
        $this->app->singleton(FieldTypes::class);
        $this->app->singleton(TextElements::class);
        $this->app->singleton(EntryExtensions::class);
        $this->app->singleton(Embeds::class);
        $this->app->singleton(MenuPanels::class);
        $this->app->singleton(TypeViews::class);
        $this->app->singleton(ModulePages::class);
        $this->app->singleton(Guards::class);
        $this->app->singleton(CollectionRules::class);
        $this->app->singleton(Locales::class);
        $this->app->singleton(PublicUrls::class);
        $this->app->singleton(SchemaFolders::class);
        // The media layer replaces it with the library.
        $this->app->singletonIf(MediaLibrary::class, NoMediaLibrary::class);
        $this->app->singleton(SchemaRepository::class, function (): SchemaRepository {
            $path = config()->string('cms.site_path');

            return new SchemaRepository(
                Cache::store(config()->string('cms.settings_cache_store')),
                $this->app->make(SchemaValidator::class),
                Layout::path($path),
                $this->app->make(SchemaFolders::class),
                $this->app->make(ModuleState::class),
            );
        });
    }

    public function boot(Settings $settings, CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        $settings->define('content.revisions', 30);
        $settings->define('content.trash_days', 30);
        // Pages a visitor gets for "/" and for an unknown address (FRONTEND.md 3.).
        $settings->define('content.home', '');
        $settings->define('content.not_found', '');
        TableOfContents::define($settings);
        // The address part of each list in the further languages (M13.3).
        $settings->define(ListPrefixes::SETTING, []);

        $this->bindRoutes();

        if (! $this->app->make(Installation::class)->isInstalled()) {
            return;
        }

        $schema = $this->app->make(SchemaRepository::class)->get();
        $this->registerCapabilities($capabilities, $schema);
        // Asked on every request, so a switched-off type is gone at once.
        $navigation->registerUsing(fn (Navigation $navigation) => $this->registerNavigation($navigation, $this->app->make(SchemaRepository::class)->get()));
        $navigation->register('content', 'menus', 'menus.index', 'menu', 'menus.manage', 940);
        $navigation->register('site', 'content_settings', 'site.content', 'archive', 'settings.system', 160, section: 'settings');
        $navigation->register('system', 'content_types', 'schema.show', 'blocks', 'developer.schema', 240, section: 'developer');
        // Search and replace over all content (M13.2).
        $capabilities->register('replace', ['replace.run']);
        $capabilities->markSiteWide(['replace.run']);
        $navigation->register('system', 'replace', 'content.replace', 'replace', 'replace.run', 218, section: 'tools');
        $this->callAfterResolving(ReplaceTargets::class, function (ReplaceTargets $targets): void {
            $targets->add('title', function (Entry $entry, Closure $visit): void {
                $entry->title = Value::string($visit(['part' => 'title'], $entry->title, false));
            });
            $targets->add('fields', function (Entry $entry, Closure $visit): void {
                $type = $this->app->make(SchemaRepository::class)->get()->type($entry->type);
                $entry->fields = $type === null ? $entry->fields : Value::map($this->app->make(FieldSet::class)->replaceText($type->fields, $entry->fields, $visit));
            });
            $targets->add('seo', function (Entry $entry, Closure $visit): void {
                $seo = $entry->seo;

                foreach (['title', 'description'] as $key) {
                    if (is_array($seo) && is_string($seo[$key] ?? null)) {
                        $seo[$key] = Value::string($visit(['part' => 'seo', 'setting' => $key], $seo[$key], false));
                    }
                }

                $entry->seo = $seo;
            });
        });

        $this->callAfterResolving(SystemHealth::class, fn (SystemHealth $health) => $health->extend(function (): Check {
            $problems = $this->app->make(SchemaRepository::class)->get()->problems;

            return new Check(
                'schema',
                $problems === [] ? CheckStatus::Ok : CheckStatus::Error,
                $problems === [] ? __('system.values.writable') : (string) count($problems),
                __('system.hints.schema'),
            );
        }));

        $this->callAfterResolving(ModuleOffers::class, fn (ModuleOffers $offers) => $offers->skipWhen(
            fn (string $address): bool => $this->app->make(SchemaRepository::class)->siteTypeAt($address) !== null,
        ));

        // A switched type disappears from the menu at once.
        Event::listen(fn (ModulesChanged $event) => $this->app->make(SchemaRepository::class)->refresh());
        // A restored backup brings its own site folder (M14.2).
        Event::listen(fn (Restored $event) => $this->app->make(SchemaRepository::class)->refresh());

        Event::listen(function (MaintenanceRan $event) use ($settings): void {
            $this->app->make(EntryService::class)->deleteUnsaved();
            $this->app->make(EntryService::class)->emptyTrash($settings->integer('content.trash_days'));
        });
    }

    /** An entry or term is only found under its own type or taxonomy. */
    private function bindRoutes(): void
    {
        $schema = fn (): Schema => $this->app->make(SchemaRepository::class)->get();
        $owner = function (CurrentRoute $route, string $parameter): string {
            $value = $route->parameter($parameter);

            return $value instanceof ContentType || $value instanceof Taxonomy ? $value->key : '';
        };

        Route::bind('contentType', fn (string $key): ContentType => $schema()->type($key) ?? abort(404));
        Route::bind('taxonomy', fn (string $key): Taxonomy => $schema()->taxonomy($key) ?? abort(404));
        Route::bind('entry', fn (string $id, CurrentRoute $route): Entry => Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', $owner($route, 'contentType'))->findOrFail($id));
        Route::bind('term', fn (string $id, CurrentRoute $route): Term => Term::query()->where('taxonomy', $owner($route, 'taxonomy'))->findOrFail($id));
    }

    private function registerCapabilities(CapabilityRegistry $capabilities, Schema $schema): void
    {
        $capabilities->register('menus', ['menus.manage']);
        $capabilities->register('content', ['entries.*', 'terms.*'], labels: [
            'entries.*' => fn (): string => __('content.all_entries'),
            'terms.*' => fn (): string => __('content.all_terms'),
        ], groupLabel: fn (): string => __('content.all_content'));

        foreach ($schema->types as $type) {
            // Its own capability covers it, there is nothing to hand out.
            if ($type->access !== null) {
                continue;
            }

            $labels = [];

            foreach (self::ENTRY_ACTIONS as $action) {
                $labels["entries.{$type->key}.{$action}"] = fn (): string => __("content.actions.{$action}");
            }

            $capabilities->register("entries.{$type->key}", array_keys($labels), labels: $labels, groupLabel: fn (): string => $this->app->make(SchemaRepository::class)->known()->types[$type->key]->plural ?? $type->plural);
        }

        foreach ($schema->taxonomies as $taxonomy) {
            $capabilities->register('taxonomies', ["terms.{$taxonomy->key}.manage"], labels: [
                "terms.{$taxonomy->key}.manage" => fn (): string => __('content.manage_terms', ['name' => $this->app->make(SchemaRepository::class)->known()->taxonomies[$taxonomy->key]->plural ?? $taxonomy->plural]),
            ], groupLabel: fn (): string => __('content.taxonomies'));
        }
    }

    /**
     * Each type is a submenu with its taxonomies, like in WordPress. A
     * taxonomy goes under the first type that uses it, or alone when none does.
     */
    private function registerNavigation(Navigation $navigation, Schema $schema): void
    {
        $order = 20;
        $placed = [];

        // A type may sit in a section of a module, e.g. the builder's "Templates", by name.
        $inSections = array_filter($schema->types, fn (ContentType $type): bool => $type->menu !== null);
        uasort($inSections, fn (ContentType $a, ContentType $b): int => strcmp($a->plural, $b->plural));

        foreach (array_values($inSections) as $index => $type) {
            $navigation->register('site', $type->plural, 'content.index', $type->icon, $type->capability('view'), 900 + $index, [$type->key], $type->menu);

            foreach (array_diff($type->taxonomies, $placed) as $key) {
                $taxonomy = $schema->taxonomy($key);

                if ($taxonomy !== null) {
                    $navigation->register('site', $taxonomy->plural, 'terms.index', 'tag', "terms.{$key}.manage", 950 + $index, [$key], $type->menu);
                    $placed[] = $key;
                }
            }
        }

        foreach ($schema->types as $type) {
            if ($type->menu !== null) {
                continue;
            }

            $section = "type.{$type->key}";
            $navigation->section($section, 'content', $type->plural, $type->icon, $order);
            $navigation->register('content', 'all', 'content.index', $type->icon, $type->capability('view'), $order, [$type->key], $section);

            foreach (array_diff($type->taxonomies, $placed) as $index => $key) {
                $taxonomy = $schema->taxonomy($key);

                if ($taxonomy !== null) {
                    $navigation->register('content', $taxonomy->plural, 'terms.index', 'tag', "terms.{$key}.manage", $order + 1 + $index, [$key], $section);
                    $placed[] = $key;
                }
            }

            $order += 10;
        }

        foreach (array_diff(array_keys($schema->taxonomies), $placed) as $key) {
            $navigation->register('content', $schema->taxonomies[$key]->plural, 'terms.index', 'tag', "terms.{$key}.manage", $order++, [$key]);
        }
    }
}
