<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Builder\Dark\DarkMode;
use App\Builder\Templates\ListContext;
use App\Content\Conditions\Conditions;
use App\Content\Conditions\Visitor;
use App\Content\Embeds\Embeds;
use App\Content\Fields\MediaLibrary;
use App\Content\Fields\TextElements;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Placeholders;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Content\Views\PageAdditions;
use App\Content\Views\TypeViews;
use App\Core\Modules\ModuleState;
use App\Core\Settings\Settings;
use App\Rendering\Cache\PageCache;
use App\Rendering\Consent\Tracking;

/**
 * A whole page for a visitor or a preview: the builder's parts when the
 * Builder module is on, otherwise the default look, in the shared layout.
 */
final readonly class PageRenderer
{
    /** The design system up to this size goes into the page: one request less before anything can be drawn (D-125). */
    private const int INLINE_CSS = 30_000;

    /** On the request: what was drawn is for this visitor alone, nobody may store it (D-166). */
    public const string PERSONAL = 'cms.personal';

    public function __construct(
        private ModuleState $modules,
        private DefaultLook $default,
        private DefaultList $defaultList,
        private Locales $locales,
        private PageCache $cache,
        private SeoHead $seo,
        private TypeViews $views,
        private PageMedia $media,
        private Settings $settings,
        private MediaLibrary $library,
        private Placeholders $placeholders,
        private PageAdditions $additions,
    ) {}

    /**
     * @param  bool  $preview  unpublished parts count too, and a bar says so
     * @param  ListPage|null  $list  what the page lists itself (a page at the search address)
     * @param  int  $number  which page of the lists on it ("/oldal/2")
     */
    public function render(Entry $entry, ContentType $type, bool $preview = false, ?ListPage $list = null, int $number = 1): string
    {
        $page = $this->content($entry, $type, new Visitor(request()), $preview, $list, $number);
        // What the modules put under the entry (the comments of a blog post).
        $after = app(Embeds::class)->appended($type->key, $entry->id);

        if ($after !== '') {
            $page = new RenderedPage($page->header, $page->main.$after, $page->footer, $page->defaultsCss, $page->designCss, $page->pageCss, $page->schema, extras: $page->extras);
        }

        return $this->layout($page, $this->seo->forEntry($entry, $type, $number), $preview);
    }

    /** An entry's parts without the frame: the builder's, or the default look (also for the API). */
    public function content(Entry $entry, ContentType $type, Visitor $visitor, bool $preview = false, ?ListPage $list = null, int $number = 1): RenderedPage
    {
        $fallback = fn (): string => $this->default->render($entry, $type);

        return $this->modules->isModuleEnabled('builder')
            ? app(BuilderPage::class)->render($entry, $type, $visitor, $preview, $fallback, $list === null ? self::numbers($entry, $number) : self::context($list))
            : new RenderedPage(main: TextElements::without($fallback()), extras: PageExtras::of([], $entry->page ?? [], kinds: Conditions::kinds($entry->page['conditions'] ?? null)));
    }

    /** The lists on an entry's page can have pages too: its address with "/oldal/2". Lists nothing itself. */
    private static function numbers(Entry $entry, int $number): ListContext
    {
        $address = rtrim((string) app(PublicUrls::class)->entry($entry), '/');

        return new ListContext([], fn (int $page): string => $page > 1 ? $address.'/'.ListPages::NUMBER."/{$page}" : ($address === '' ? '/' : $address), $number);
    }

    /** An archive, the pages of a term, or the search: its list template, or the built-in list. */
    public function renderList(ListPage $list, bool $preview = false): string
    {
        $fallback = fn (): string => $this->defaultList->render($list);
        $data = [
            'title' => ['kind' => 'text', 'value' => $list->title],
            'url' => ['kind' => 'url', 'value' => ($list->url)(1)],
            'description' => ['kind' => 'text', 'value' => $list->description],
            ...($list->listing === null ? [] : $this->views->ofList($list->types)?->listValues(($list->url)(1), $list->termId, $list->listing) ?? []),
        ];
        $page = $this->modules->isModuleEnabled('builder')
            ? app(BuilderPage::class)->renderList($list->template, $list->frameType, $data, self::context($list), new Visitor(request()), $preview, $fallback)
            : new RenderedPage(main: $fallback());

        return $this->layout($page, $this->seo->forList($list), $preview);
    }

    /** A page a module draws itself (the cart), between the header and the footer of the site. */
    public function renderModule(ModulePage $module, string $address): string
    {
        $list = new ListPage('module', 'page', $module->title, '', [], fn (int $number): string => $address);
        $fallback = fn (): string => $module->html;
        // Its own template (M15, D-121), or the frame of the pages around it.
        $page = $this->modules->isModuleEnabled('builder')
            ? app(BuilderPage::class)->renderModule($module, $address, new Visitor(request()), $fallback)
                ?? app(BuilderPage::class)->renderList($list->template, $list->frameType, [], self::context($list), new Visitor(request()), false, $fallback)
            : new RenderedPage(main: $fallback());

        return $this->layout($page->withoutScripts(), $this->seo->forModule($module->title), tracking: ! $module->private, recorders: false);
    }

    private static function context(ListPage $list): ListContext
    {
        return new ListContext($list->types, $list->address(...), $list->page, $list->termId, $list->search, $list->listing, $list->versions, $list->any);
    }

    /** The shared frame of every page: language, head, CSS, the parts. */
    public function layout(RenderedPage $page, PageHead $head, bool $preview = false, bool $tracking = true, bool $recorders = true): string
    {
        $page = $this->media->apply($page);

        if ($page->extras->isPersonal) {
            request()->attributes->set(self::PERSONAL, true);
        }

        $isInline = strlen($page->designCss) <= self::INLINE_CSS;
        $darkMode = $this->modules->isModuleEnabled('builder') ? app(DarkMode::class) : null;
        $dark = $darkMode?->page($page->extras->theme, $this->locales->current());

        $html = view('rendering.page', [
            'lang' => substr($this->locales->current(), 0, 2),
            'head' => $head,
            'page' => $page,
            'dark' => $dark,
            'designUrl' => $isInline ? null : $this->cache->asset($dark === null ? $page->designCss : $darkMode->css($page->designCss)),
            'designCss' => $isInline ? $page->designCss : '',
            'icon' => $this->icon(),
            'prefetch' => $preview ? null : $this->prefetchRules(),
            'baseCss' => BaseCss::for($page->header.$page->main.$page->footer),
            'preview' => $preview,
            'additions' => $this->additions->end($page->header.$page->main.$page->footer, $tracking && ! $preview),
            'extras' => $page->extras,
            // Beside the site's own codes, what the page's wait for (the cookie banner).
            'waits' => [...$page->extras->waitsFor($page->header.$page->main.$page->footer), ...$this->additions->waits()],
            'tracking' => $tracking && ! $preview,
            // The services that film the page (Trackers): not where the visitor's own data stands.
            'recorders' => $recorders,
            // A page without the measuring codes may still have something to tell them.
            'measure' => ! $tracking && ! $preview && str_contains($page->main, 'data-cms-measure') && app(Tracking::class)->measures(),
            'robots' => implode(', ', $preview ? ['noindex'] : $head->robots),
        ])->render();

        // The prices named in the texts, wherever they stand (App\Prices).
        $html = $this->placeholders->html($html);

        // Every style of the page gets its dark twin, those of the modules and of the custom CSS too.
        $html = $dark === null ? $html : $darkMode->styles($html);

        // Last of all: nothing may work on the words in the source.
        return $this->additions->signed($html);
    }

    /** @return array{url: string, png: bool} the icon of the browser tab; without one the browser is told not to look for it */
    private function icon(): array
    {
        $id = $this->settings->string('seo.icon');
        $icon = $id === '' ? null : ($this->library->summaries([$id])[$id] ?? null);

        return ['url' => $icon === null ? 'data:,' : ($icon['extension'] === 'svg' ? $icon['url'] : ($icon['thumb'] ?? $icon['url'])), 'png' => ($icon['extension'] ?? '') === 'png'];
    }

    /**
     * A page is fetched when the pointer rests on its link, so it opens at once
     * (speculation rules; other browsers skip them). Only pages that are the
     * same for everybody: not the admin, the cart and the like, or an address
     * with a query, a file or a key in it.
     */
    private function prefetchRules(): string
    {
        $admin = config()->string('cms.admin_path');
        $own = [];

        foreach ([$admin, 'media', 'api', 'hozzaszolas', ...app(ModulePages::class)->paths()] as $path) {
            $own[] = "/{$path}*";

            if ($this->locales->isMultilingual()) {
                $own[] = "/*/{$path}*";
            }
        }

        return json_encode(['prefetch' => [[
            'where' => ['and' => [
                ['href_matches' => '/*'],
                ['not' => ['href_matches' => [...$own, '/*\\?*', '/*.*']]],
                ['not' => ['selector_matches' => '[download],[target=_blank],[rel~=nofollow]']],
            ]],
            'eagerness' => 'moderate',
        ]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }
}
