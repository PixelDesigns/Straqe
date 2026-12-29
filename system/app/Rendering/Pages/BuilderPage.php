<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Builder\Blocks\BlockTree;
use App\Builder\Blocks\BuilderMedia;
use App\Builder\Blocks\BuilderSections;
use App\Builder\Blocks\TextBlocks;
use App\Builder\Design\DesignSystem;
use App\Builder\Design\StyleClasses;
use App\Builder\Media\YoutubeLists;
use App\Builder\Rendering\BlockRenderer;
use App\Builder\Rendering\Conditions;
use App\Builder\Rendering\OnePageNav;
use App\Builder\Rendering\RenderContext;
use App\Builder\Rendering\ShownPage;
use App\Builder\Styles\StyleCompiler;
use App\Builder\Templates\BreadcrumbMarkup;
use App\Builder\Templates\DynamicData;
use App\Builder\Templates\EmbedMarkup;
use App\Builder\Templates\FaqSchema;
use App\Builder\Templates\LanguageMarkup;
use App\Builder\Templates\ListContext;
use App\Builder\Templates\MenuMarkup;
use App\Builder\Templates\PublicTypes;
use App\Builder\Templates\QueryRunner;
use App\Builder\Templates\ShareTarget;
use App\Builder\Templates\SocialMarkup;
use App\Content\Conditions\Conditions as Rules;
use App\Content\Conditions\Facts;
use App\Content\Conditions\Visitor;
use App\Content\Entries\PageSettings;
use App\Content\Fields\TextElements;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Core\Settings\SiteTime;
use App\Rendering\Cache\PageCache;
use Closure;

/**
 * The builder's part of a page (BUILDER.md, FRONTEND.md 3. and 5.): header
 * and footer of the type, the content from a template, the entry's own
 * tree, or nothing (then the default look fills in), the results of the
 * list elements, and the CSS in the order of D-060. Used only while the
 * Builder module is on.
 */
final readonly class BuilderPage
{
    public function __construct(
        private BuilderSections $sections,
        private BlockRenderer $renderer,
        private StyleCompiler $styles,
        private DesignSystem $design,
        private StyleClasses $classes,
        private BuilderMedia $media,
        private DynamicData $data,
        private QueryRunner $queries,
        private Conditions $conditions,
        private TextBlocks $texts,
    ) {}

    /**
     * An entry's page.
     *
     * @param  Visitor  $visitor  who it is drawn for: the display conditions ask
     * @param  bool  $drafts  also unpublished headers, footers and templates (preview)
     * @param  (Closure(): string)|null  $fallback  the default look when the builder has no content for it
     * @param  ListContext|null  $list  what the page lists itself (the search page)
     */
    public function render(Entry $entry, ContentType $type, Visitor $visitor, bool $drafts, ?Closure $fallback = null, ?ListContext $list = null): RenderedPage
    {
        $template = $this->sections->templateFor($entry, publishedOnly: ! $drafts);
        /** @var list<array<string, mixed>> $own */
        $own = $type->supports('builder') ? ($entry->blocks ?? []) : [];
        /** @var list<array<string, mixed>> $main */
        $main = $template === null ? $own : ($template->blocks ?? []);

        // Its own public address, also in the preview: the menu marks it, a form is sent there.
        $path = (string) app(PublicUrls::class)->entry($entry);

        return $this->compose($type->key, $path, $main, $template === null ? null : $own, $template === null ? [] : $this->data->values($entry, $type), $list, $visitor, $drafts, $fallback, $entry, $template->page ?? []);
    }

    /**
     * A list's page: an archive or the pages of a term, with the list
     * template of the type or taxonomy ($key, e.g. "taxonomy:category").
     *
     * @param  array<string, array{kind: string, value: string}>  $data  the list's own title, address, description
     * @param  Closure(): string  $fallback
     */
    public function renderList(string $key, string $frameType, array $data, ListContext $list, Visitor $visitor, bool $drafts, Closure $fallback): RenderedPage
    {
        $template = $this->sections->archiveTemplateFor($key, publishedOnly: ! $drafts);
        /** @var list<array<string, mixed>> $main */
        $main = $template === null ? [] : ($template->blocks ?? []);

        return $this->compose($frameType, ($list->url)(1), $main, null, $data, $list, $visitor, $drafts, $fallback, settings: $template->page ?? []);
    }

    /**
     * A module's page (the cart) in its builder template, the page itself
     * where its element embeds it; null when it has no template.
     */
    public function renderModule(ModulePage $module, string $path, Visitor $visitor, Closure $fallback): ?RenderedPage
    {
        $template = $module->embed === null ? null : $this->sections->moduleTemplateFor($module->embed, publishedOnly: true);

        if ($template === null) {
            return null;
        }

        $pages = app(ModulePages::class);
        $pages->show($module);

        try {
            /** @var list<array<string, mixed>> $main */
            $main = $template->blocks ?? [];

            // Its name, for a title bound in the template and for the breadcrumbs.
            return $this->compose('page', $path, $main, null, ['title' => ['kind' => 'text', 'value' => $module->title]], null, $visitor, false, $fallback, settings: self::withoutScripts($template->page ?? []));
        } finally {
            $pages->show(null);
        }
    }

    /**
     * One element of a written text, alone (the preview in the editor).
     *
     * @param  array<mixed>  $node
     */
    public function element(array $node, Visitor $visitor): ?RenderedPage
    {
        $clean = $this->texts->clean([...$node, 'id' => is_string($node['id'] ?? null) ? $node['id'] : 'preview']);

        if ($clean === null) {
            return null;
        }

        // The videos of a list just picked.
        app(YoutubeLists::class)->prepare(StyleCompiler::flatten([$clean]));
        $page = $this->compose('', '', [$clean], null, [], null, $visitor, true, null, settings: ['header' => false, 'footer' => false]);

        // Without the popups of the site.
        return new RenderedPage(main: $page->main, defaultsCss: $page->defaultsCss, designCss: $page->designCss, pageCss: $page->pageCss);
    }

    /** A header that stays at the top (its "sticky" field): always, or only while scrolling up. */
    private static function sticky(string $html, ?Entry $header): string
    {
        $mode = $header?->fields['sticky'] ?? null;

        return $html !== '' && in_array($mode, ['always', 'smart'], true) ? "<div class=\"cms-header\" data-cms-sticky=\"{$mode}\">{$html}</div>" : $html;
    }

    /**
     * @param  list<array<string, mixed>>  $main
     * @param  list<array<string, mixed>>|null  $own  the entry's tree for the template-content element
     * @param  array<string, array{kind: string, value: string}>  $data
     * @param  (Closure(): string)|null  $fallback
     * @param  array<string, mixed>  $settings  the page settings of the template it is drawn with
     */
    private function compose(string $frameType, string $path, array $main, ?array $own, array $data, ?ListContext $list, Visitor $visitor, bool $drafts, ?Closure $fallback, ?Entry $entry = null, array $settings = []): RenderedPage
    {
        $look = PageSettings::over($settings, $entry->page ?? []);
        $header = ($look['header'] ?? true) ? $this->sections->frameFor('header', $frameType, publishedOnly: ! $drafts) : null;
        $footer = ($look['footer'] ?? true) ? $this->sections->frameFor('footer', $frameType, publishedOnly: ! $drafts) : null;
        /** @var list<array<string, mixed>> $headerTree */
        $headerTree = $header === null ? [] : ($header->blocks ?? []);
        /** @var list<array<string, mixed>> $footerTree */
        $footerTree = $footer === null ? [] : ($footer->blocks ?? []);
        // The popups of the site (D-130): drawn after the footer, when their time has come.
        $popups = $this->sections->popupsFor($frameType, ! $drafts, app(SiteTime::class)->toInput(...), $entry);
        // The elements standing in the entry's written texts (D-175), drawn where the text shows.
        $inText = $entry === null ? [] : $this->texts->ofFields($entry->fields ?? []);
        $all = [...$headerTree, ...$main, ...$footerTree, ...$popups, ...$inText];
        $sections = $this->sections->treesFor([...$all, ...($own ?? [])]);
        // What the conditions on the page ask, and when one of them turns: also of those that hide something now.
        $whole = [...$all, ...($own ?? []), ...array_merge([], ...array_values($sections))];
        $kinds = [...Conditions::kinds($whole), ...Rules::kinds($entry->page['conditions'] ?? null)];
        $now = app(SiteTime::class)->toInput(now());
        $flips = Conditions::nextChange($whole, $now);
        // With no content of its own it gets the default look; not when all of it is hidden from this visitor.
        $hasContent = $main !== [];

        // From here on there is nothing on the page this visitor must not see (D-166).
        if ($kinds !== []) {
            $facts = new Facts($visitor, app(Locales::class)->current(), $now, $data !== [] || $entry === null ? $data : $this->entryData($entry), $entry === null ? null : Facts::page($entry));
            $repeated = $this->conditions->repeated($whole);
            [$headerTree, $main, $footerTree, $popups] = array_map(fn (array $tree): array => $this->conditions->prune($tree, $facts), [$headerTree, $main, $footerTree, $popups]);
            $own = $own === null ? null : $this->conditions->prune($own, $facts);

            foreach ($sections as $id => $tree) {
                $sections[$id] = $this->conditions->prune($tree, in_array($id, $repeated, true) ? $facts->withData(null) : $facts);
            }
        }

        $nav = '';

        if (is_array($look['onepage'] ?? null)) {
            $main = OnePageNav::named($main);
            $own = $own === null ? null : OnePageNav::named($own);
            // Where the template shows the entry's own content, its sections.
            $parts = array_merge([], ...array_map(fn (array $node): array => ($node['type'] ?? null) === 'template-content' ? ($own ?? []) : [$node], $main));
            $nav = OnePageNav::render($parts, $look['onepage'], ['nav' => (string) __('public.one_page'), 'part' => (string) __('public.one_page_part')]);
        }

        $all = [...$headerTree, ...$main, ...$footerTree, ...$popups, ...$inText];
        $sections += $own === null ? [] : [BuilderSections::CONTENT => $own];
        $everything = [...$all, ...array_merge([], ...array_values($sections))];
        $queries = $this->queries->run($everything, $list, $entry);
        $bound = [$data, ...array_merge([], ...array_column($queries, 'items'))];
        $sets = $this->media->sets($everything);
        $mediaIds = [...BlockTree::mediaIds($everything), ...array_merge([], ...array_values($sets))];

        foreach ($bound as $values) {
            array_push($mediaIds, ...DynamicData::mediaIds($values));
        }

        $media = $this->media->forIds(array_values(array_unique($mediaIds)));
        $menus = app(MenuMarkup::class)->forTree($everything, $path);
        $embeds = app(EmbedMarkup::class)->forTree($everything, $path, $entry?->id);
        $context = new RenderContext($media, classes: $this->classes->names(), sections: $sections, data: $data, queries: $queries, menus: $menus, embeds: $embeds,
            prefix: app(PublicUrls::class)->prefix(), languages: app(LanguageMarkup::class)->render($entry, $list->versions ?? []),
            social: app(SocialMarkup::class)->render(), share: ShareTarget::of($path, $entry?->title),
            locale: app(Locales::class)->current(), now: $now,
            breadcrumbs: app(BreadcrumbMarkup::class)->render($entry, $data['title']['value'] ?? null), sets: $sets, drawings: $this->media->drawings($everything), types: app(PublicTypes::class)->names());

        // A date condition that flips later: the stored pages go then (M12.3). So does a list by "today".
        $midnight = $this->queries->nextChange($everything);
        $flips = $midnight !== null && ($flips === null || strcmp($midnight, $flips) < 0) ? $midnight : $flips;

        if ($flips !== null) {
            app(PageCache::class)->expireAt($flips);
        }

        $page = ShownPage::of($entry, $entry->type ?? $frameType);
        $context = $context->withPage($page);
        $drawn = ! $hasContent && $fallback !== null ? $fallback() : $this->renderer->render($main, $context);

        // The reading time is that of the content, known only once it is drawn; then what shows it is drawn again.
        if ($entry !== null && $this->shows('reading-time', $everything)) {
            $context = $context->withPage($page->withWords($this->wordsOf($own, $data, $drawn, $context)));
            $drawn = ! $hasContent ? $drawn : $this->renderer->render($main, $context);
        }

        return new RenderedPage(
            header: self::sticky(TextElements::without($this->renderer->render($headerTree, $context)), $header),
            main: $this->withElements($drawn, $inText, $context),
            footer: TextElements::without($this->renderer->render([...$footerTree, ...$popups], $context)),
            defaultsCss: $this->styles->compileDefaults($all, $sections),
            designCss: $this->design->css(),
            pageCss: $this->styles->compileElements($all, $media, $sections),
            schema: FaqSchema::from([...$main, ...$inText]),
            extras: PageExtras::of($settings, $entry->page ?? [], $nav, $kinds),
        );
    }

    /**
     * The address of a module's page may be a secret (an order): no code of
     * others runs there (D-146), only the template's CSS stays.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private static function withoutScripts(array $settings): array
    {
        $css = $settings['code']['css'] ?? null;
        unset($settings['code']);

        return is_string($css) ? [...$settings, 'code' => ['css' => $css]] : $settings;
    }

    /** @return array<string, array{kind: string, value: string}> for the conditions of a page drawn without a template */
    private function entryData(Entry $entry): array
    {
        $type = app(SchemaRepository::class)->get()->type($entry->type);

        return $type === null ? [] : $this->data->values($entry, $type, whole: false);
    }

    /**
     * The elements in the place the text keeps for them. What is not the
     * entry's own (another entry's text in a list) is not drawn.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private function withElements(string $html, array $nodes, RenderContext $context): string
    {
        $byId = array_column($nodes, null, 'id');

        // Once more, for a global section that shows the text it stands in.
        return TextElements::without(TextElements::map($html, function (array $node) use ($byId, $context): string {
            $own = is_string($node['id'] ?? null) ? $byId[$node['id']] ?? null : null;
            $drawn = $own === null ? '' : $this->renderer->render([$own], $context);

            return $drawn === '' ? '' : '<div class="cms-element">'.$drawn.'</div>';
        }));
    }

    /** @param  list<array<string, mixed>>  $tree */
    private function shows(string $type, array $tree): bool
    {
        foreach (StyleCompiler::flatten($tree) as $node) {
            if (($node['type'] ?? null) === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * The words of the entry's own content where a template shows it (not
     * those of the related articles beside it), or of everything drawn.
     *
     * @param  list<array<string, mixed>>|null  $own
     * @param  array<string, array{kind: string, value: string}>  $data
     */
    private function wordsOf(?array $own, array $data, string $drawn, RenderContext $context): int
    {
        $html = $own === null ? '' : $this->renderer->render($own, $context);

        foreach ($own === null ? [] : $data as $value) {
            $html .= $value['kind'] === 'html' ? ' '.$value['value'] : '';
        }

        return ShownPage::words($html) ?: ShownPage::words($drawn);
    }
}
