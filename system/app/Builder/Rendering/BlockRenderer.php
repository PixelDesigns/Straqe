<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Builder\Blocks\BuilderMedia;
use App\Builder\Elements\ElementDefinition;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Elements\Icons;
use App\Builder\Styles\StyleValue;
use App\Builder\Templates\DynamicData;
use App\Core\Language\LocalizedText;
use App\Core\System\Value;

/**
 * Turns the element tree into HTML. The settings are escaped here, before the
 * template sees them, so a template cannot forget it. The same steps are in
 * resources/js/builder/render.ts; the parity tests compare the two.
 */
final readonly class BlockRenderer
{
    /** The boxes that can be a link as a whole. */
    private const array LINKABLE = ['container', 'block'];

    /** What may not stand inside a link. */
    private const string INTERACTIVE = '/<(?:a|button|input|select|textarea|iframe|details|label)[ >]/';

    /** Global sections inside global sections, at most this deep. */
    public const int MAX_EMBEDDED = 5;

    /** The entry's own tree, drawn by the template-content element. */
    public const string CONTENT = '@content';

    /** The place of a section under a menu item. */
    private const string PANEL = '/<!--panel:([0-9a-z]{26})-->/';

    /** Data named inside a text; the keys are those of DynamicData::KEY. */
    private const string TOKEN = '/\{((?:title|url|published_at|excerpt|author|description)|(?:fields|terms|shop|event|document|row)\.[a-z][a-z0-9_]{0,39})\}/';

    public function __construct(private ElementRegistry $elements, private TemplateRenderer $templates) {}

    /**
     * @param  list<array<string, mixed>>  $tree
     * @param  list<string>  $within  global sections being drawn, so one cannot hold itself
     */
    public function render(array $tree, RenderContext $context, array $within = []): string
    {
        return implode('', array_map(fn (array $node): string => $this->node($node, $context, $within), $tree));
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $within
     */
    private function node(array $node, RenderContext $context, array $within): string
    {
        $definition = $this->elements->find(Value::string($node['type'] ?? ''));

        // The id goes into class names and selectors as it is.
        if ($definition === null || ! self::isId($node['id'] ?? null)) {
            return '';
        }

        // Its display conditions (M12.3): a failed one leaves it out, with all inside it.
        if (! Conditions::pass($node, $context)) {
            return '';
        }

        /** @var list<array<string, mixed>> $children */
        $children = is_array($node['children'] ?? null) ? $node['children'] : [];
        $tag = is_string($node['tag'] ?? null) && in_array($node['tag'], $definition->tags, true) ? $node['tag'] : $definition->defaultTag;
        /** @var array<string, mixed> $settings */
        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

        $prepared = $this->settings($definition, $settings, $context, Value::string($node['id']));

        // The sections that drop down in a menu (MenuMarkup). The end is marked for the pictures of the page (PageMedia).
        if ($definition->type === 'menu') {
            $prepared['menu'] = (string) preg_replace_callback(self::PANEL, function (array $match) use ($context, $within): string {
                $html = $this->embedded($match[1], $context, $within);

                return $html === '' ? '' : '<div class="b-menu-panel">'.$html.'</div><!--/panel-->';
            }, is_string($prepared['menu']) ? $prepared['menu'] : '');
        }

        $inner = match (true) {
            $definition->slides => $this->slides($definition, Value::string($node['id']), $children, $settings, $context, $within),
            $definition->type === 'video-gallery' && ($settings['source'] ?? null) === 'playlist' => $this->videos(Value::string($node['id']), $settings, $context, $within),
            $definition->loop => $this->loop(Value::string($node['id']), $children, $settings, $context, $within),
            $definition->rows !== null => $this->rows($settings[$definition->rows] ?? null, $children, $settings, $context, $within),
            $definition->embeds === self::CONTENT => $this->embedded(self::CONTENT, $context, $within),
            $definition->embeds !== null => $this->embedded($settings[$definition->embeds] ?? null, $context, $within),
            $definition->item !== null => $this->render($children, $context->withUp(['id' => Value::string($node['id']), ...$prepared]), $within),
            $definition->nestable => $this->render($children, $context, $within),
            default => '',
        };

        // On the canvas the tab list, which the script makes on the page, is drawn from the names.
        if ($definition->type === 'tabs' && $context->editor) {
            $prepared['names'] = $this->names($children, $context);
        }

        // A box that is a link as a whole; not around another link or button, which HTML does not allow.
        if (in_array($definition->type, self::LINKABLE, true) && $prepared['link'] !== null) {
            if (preg_match(self::INTERACTIVE, $inner) === 1) {
                $prepared['link'] = null;
            } else {
                $tag = 'a';
            }
        }

        return $this->templates->render($definition->template, [
            'id' => Value::string($node['id']),
            'prefix' => $context->prefix,
            // On the builder's canvas: an element with nothing to show yet may draw a place to click.
            'editor' => $context->editor,
            // The language of the page, for what names it in the markup (the captions of a video).
            'lang' => substr($context->locale, 0, 2),
            'languages' => $context->languages,
            'social' => $context->social,
            'crumbs' => $context->breadcrumbs,
            'share_url' => $context->share['url'],
            'share_title' => $context->share['title'],
            'tag' => $tag,
            'attrs' => $this->attributes($node, $definition, $context, $tag),
            's' => $prepared,
            // Of the content slides element a slide is in: what draws all of them alike.
            'slide' => $context->slide,
            // Of the element an item is in.
            'up' => $context->up,
            'children' => $inner,
        ]);
    }

    /** @return array{all: string, picked: bool, list: list<array{key: string, label: string}>} */
    private static function types(mixed $value, RenderContext $context): array
    {
        $picked = array_intersect_key($context->types, array_flip(array_filter(is_array($value) ? $value : [], is_string(...))));
        $shown = $picked === [] ? $context->types : $picked;

        return [
            'all' => implode(',', array_keys($picked)),
            'picked' => $picked !== [],
            'list' => array_map(fn (string $key, string $name): array => ['key' => $key, 'label' => Html::escape($name)], array_keys($shown), array_values($shown)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return list<array{name: mixed, icon: mixed}>
     */
    private function names(array $children, RenderContext $context): array
    {
        $names = [];

        foreach ($children as $child) {
            $definition = $this->elements->find(Value::string($child['type'] ?? ''));

            if ($definition !== null && $definition->type === 'tab') {
                $prepared = $this->settings($definition, Value::map($child['settings'] ?? null), $context, '');
                $names[] = ['name' => $prepared['name'], 'icon' => $prepared['icon']];
            }
        }

        return $names;
    }

    /**
     * The slides of the content slides element: the ones typed by hand, or
     * one for every entry, row or picture its source gives (SlideData).
     *
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $within
     */
    private function slides(ElementDefinition $definition, string $id, array $children, array $settings, RenderContext $context, array $within): string
    {
        $choice = function (string $key) use ($definition, $settings): string {
            $setting = $definition->setting($key);
            $value = $settings[$key] ?? null;

            return is_string($value) && in_array($value, $setting['options'] ?? [], true) ? $value : Value::string($setting['default'] ?? '');
        };
        $inside = $context->withSlide($choice('level'), $choice('layout'));
        $rows = SlideData::rows($id, $settings, $context);

        if ($rows === null) {
            return $this->render($children, $inside, $within);
        }

        if ($rows === []) {
            $empty = is_string($settings['empty'] ?? null) ? $settings['empty'] : '';

            return $empty === '' ? '' : '<p class="b-query-empty">'.Html::escape($empty).'</p>';
        }

        $html = '';

        foreach ($rows as $index => $data) {
            // Not selectable on its own: it is drawn from the data.
            $html .= $this->node([
                'id' => SlideData::id($id, $index),
                'type' => 'content-slide',
                'settings' => SlideData::settings($definition, $settings, $data, $context->locale),
            ], $inside->embedded()->withData($data), $within);
        }

        return $html;
    }

    /**
     * The videos of a YouTube list (YoutubeLists), each like one typed by hand.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $within
     */
    private function videos(string $id, array $settings, RenderContext $context, array $within): string
    {
        $html = '';

        foreach ($context->queries[$id]['items'] ?? [] as $index => $video) {
            $html .= $this->node([
                'id' => SlideData::id($id, $index),
                'type' => 'video',
                'settings' => [
                    'source' => 'youtube',
                    'url' => $video['url']['value'] ?? '',
                    'title' => ['dynamic' => 'title'],
                    'poster' => ['dynamic' => 'image'],
                    'playback' => $settings['playback'] ?? 'inline',
                ],
            ], $context->embedded()->withData($video), $within);
        }

        return $html;
    }

    /**
     * The children once for every row of the repeater field the element is
     * bound to: the row's data beside that of the entry; a note when there
     * is no row.
     *
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $within
     */
    private function rows(mixed $bound, array $children, array $settings, RenderContext $context, array $within): string
    {
        $key = is_array($bound) && is_string($bound['dynamic'] ?? null) ? $bound['dynamic'] : '';
        $data = $context->data[$key] ?? null;
        $rows = $data !== null && $data['kind'] === 'rows' ? DynamicData::rows($data['value']) : [];

        if ($rows === []) {
            $empty = is_string($settings['empty'] ?? null) ? $settings['empty'] : '';

            return $empty === '' ? '' : '<p class="b-query-empty">'.Html::escape($empty).'</p>';
        }

        $html = '';

        foreach ($rows as $row) {
            $html .= $this->render($children, $context->withData([...$context->data, ...$row]), $within);
        }

        return $html;
    }

    /**
     * The children once for every entry the server found for the list
     * (RenderContext::$queries), each with that entry's data; a note when
     * there is none, and the page numbers when there are more pages.
     *
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $within
     */
    private function loop(string $id, array $children, array $settings, RenderContext $context, array $within): string
    {
        $query = $context->queries[$id] ?? null;

        if ($query === null) {
            return '';
        }

        if ($query['items'] === []) {
            $empty = is_string($settings['empty'] ?? null) ? $settings['empty'] : '';

            return $empty === '' ? '' : '<p class="b-query-empty">'.Html::escape($empty).'</p>';
        }

        $html = '';

        foreach ($query['items'] as $item) {
            $html .= $this->render($children, $context->withData($item), $within);
        }

        if (count($query['links']) > 1) {
            $more = $query['more'] ?? '';
            $html .= '<nav class="b-pagination" aria-label="'.Html::escape($query['label']).'"'.($more === '' ? '' : ' data-cms-more="'.Html::escape($more).'"').'>';

            foreach ($query['links'] as $link) {
                $html .= $link['current']
                    ? '<span aria-current="page">'.Html::escape($link['label']).'</span>'
                    : '<a href="'.Html::escape($link['url']).'">'.Html::escape($link['label']).'</a>';
            }

            $html .= '</nav>';
        }

        return $html;
    }

    /** @param list<string> $within */
    private function embedded(mixed $sectionId, RenderContext $context, array $within): string
    {
        if (! is_string($sectionId) || in_array($sectionId, $within, true) || count($within) >= self::MAX_EMBEDDED) {
            return '';
        }

        return $this->render($context->sections[$sectionId] ?? [], $context->embedded(), [...$within, $sectionId]);
    }

    /**
     * The texts of a module's page its element changes (ModuleText): its
     * settings of the same name; the rest keep their own.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function texts(string $html, array $settings): string
    {
        if (! str_contains($html, '<!--cms-text:')) {
            return $html;
        }

        return (string) preg_replace_callback('/<!--cms-text:([a-z]+)-->(.*?)<!--\/cms-text-->/s', function (array $match) use ($settings): string {
            $text = $settings[$match[1]] ?? null;

            return is_string($text) && trim($text) !== '' ? Html::escape(trim($text)) : $match[2];
        }, $html);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function settings(ElementDefinition $definition, array $settings, RenderContext $context, string $id): array
    {
        $prepared = [];

        foreach ($definition->settings as $setting) {
            $raw = $settings[$setting['key']] ?? null;
            $value = self::dynamic($raw, $setting['type'], $context);
            // A text typed here may name data in braces ("From {fields.price}"); what comes from the entry itself is left alone.
            $value = is_string($raw) ? self::tokens($raw, $context, escaped: in_array($setting['type'], ['richtext', 'code'], true)) : $value;
            $default = $setting['default'] ?? null;
            // A built-in text ("Menu", "Close") in the language of the page.
            $default = is_array($default) && $setting['type'] === 'text' ? LocalizedText::of($default, $context->locale) : $default;

            $prepared[$setting['key']] = is_string($raw) && $raw !== '' && isset($setting['marks']) ? self::marked($raw, $setting, $settings, $context) : match ($setting['type']) {
                'text' => Html::escape(is_string($value) && $value !== '' ? $value : (is_string($default) ? $default : '')),
                'textarea' => str_replace("\n", '<br>', Html::escape(str_replace("\r\n", "\n", is_string($value) ? $value : ''))),
                // Cleaned when they are saved (BlockValidator).
                'richtext', 'code' => is_string($value) ? $value : '',
                'list' => array_values(array_map(fn (mixed $item): string => Html::escape((string) $item), array_filter(is_array($value) ? $value : [], is_string(...)))),
                'select' => is_string($value) && in_array($value, $setting['options'] ?? [], true) ? $value : (is_string($default) ? $default : ($setting['options'][0] ?? '')),
                'toggle' => is_bool($value) ? $value : $default === true,
                // Checked when saved (BlockValidator::number); anything else is the default.
                'number' => is_int($value) ? $value : (is_int($default) ? $default : 0),
                'color' => is_string($value) && StyleValue::isValid(['name' => 'color', 'group' => '', 'kind' => 'color'], $value) ? $value : '',
                'icon' => Icons::svg(is_string($value) && $value !== '' ? $value : (is_string($default) ? $default : '')),
                'media' => is_string($value) ? $this->media($value, $context) : null,
                'gallery' => array_values(array_filter(array_map(fn (mixed $id): ?array => is_string($id) ? $this->media($id, $context) : null, is_array($value) ? $value : []))),
                'link' => $this->link($value),
                // Content types by name; none picked is every one of them.
                'types' => self::types($value, $context),
                'entry' => is_string($value) ? $value : null,
                // Run by the server before drawing (RenderContext::$queries).
                'query' => null,
                // Only names the field whose rows repeat the children.
                'rows' => null,
                // Drawn by the server before the page (MenuMarkup).
                'menu' => is_string($value) ? ($context->menus[$value] ?? '') : '',
                // Drawn by its module (EmbedMarkup); nothing when the module is off.
                'embed' => ($id = $value ?? $default) !== null && is_string($id) ? self::texts($context->embeds[($setting['source'] ?? '').':'.$id] ?? '', $settings) : '',
                // A module's own part of the entry or list drawn (TypeView).
                'module' => ($found = $context->data[$setting['source'] ?? ''] ?? null) !== null && $found['kind'] === 'module' ? $found['value'] : '',
                default => null,
            };
        }

        // An icon also as a CSS mask ("…_mask"): what draws it before a row of a list, in any colour.
        foreach ($definition->settings as $setting) {
            if ($setting['type'] === 'icon') {
                $svg = $prepared[$setting['key']] ?? '';
                $svg = is_string($svg) ? $svg : '';
                $prepared[$setting['key'].'_mask'] = $svg === '' ? '' : "url('data:image/svg+xml,".rawurlencode($svg)."')";
            }
        }

        // A gallery of a folder: the pictures the server found in it (BuilderMedia::sets), not the picked ones.
        if ($definition->type === 'gallery' && ($key = BuilderMedia::setKey($settings)) !== null) {
            $prepared['images'] = array_values(array_filter(array_map(fn (string $id): ?array => $this->media($id, $context), $context->sets[$key] ?? [])));
        } elseif ($definition->type === 'gallery' && ($settings['source'] ?? null) === 'folder') {
            $prepared['images'] = [];
        }

        // Pictures of the entries a query found: the products of a shop, the newest posts.
        if ($definition->type === 'gallery' && ($settings['source'] ?? null) === 'query') {
            $prepared['images'] = [];

            foreach ($context->queries[Value::string($id)]['items'] ?? [] as $row) {
                $picture = $this->picture($settings, $row, $context);

                if ($picture !== null) {
                    $prepared['images'][] = [...$picture['media'], 'alt' => $picture['title'], 'href' => $prepared['entry_link'] ? ($picture['link']['href'] ?? null) : null];
                }
            }
        }

        if ($definition->type === 'image' && ($settings['source'] ?? null) === 'query') {
            $picture = $this->picture($settings, $context->queries[Value::string($id)]['items'][0] ?? [], $context);
            $prepared['image'] = $picture['media'] ?? null;

            if ($picture !== null) {
                $prepared['alt'] = $prepared['alt'] !== '' ? $prepared['alt'] : $picture['title'];
                $prepared['link'] ??= $prepared['entry_link'] ? $picture['link'] : null;
                $prepared['caption'] = $prepared['caption'] === '' && $prepared['entry_caption'] ? $picture['title'] : $prepared['caption'];
            }
        }

        if ($definition->type === 'map') {
            $prepared = [...$prepared, ...MapData::map(is_string($prepared['source']) ? $prepared['source'] : '', $settings)];
        }

        if ($definition->type === 'map-place') {
            $prepared = [...$prepared, ...MapData::place($settings)];
        }

        // A file of the library, or one elsewhere: that is asked for only when it is played.
        if ($definition->type === 'audio') {
            $away = $prepared['source'] === 'url';
            $url = $away ? Html::escape(self::webAddress(self::dynamic($settings['url'] ?? null, 'text', $context))) : ($prepared['audio']['url'] ?? '');
            $prepared['src'] = $url;
            $prepared['load'] = $away ? 'none' : $prepared['preload'];
        }

        // Words that change, and whether there is anything to highlight.
        if ($definition->type === 'heading') {
            $text = is_string($prepared['text']) ? $prepared['text'] : '';

            if ($prepared['words_mode'] !== 'none' && is_array($prepared['words'])) {
                $text = InlineMarks::changing($text, array_values(array_filter($prepared['words'], is_string(...))), is_string($prepared['words_mode']) ? $prepared['words_mode'] : '', is_string($prepared['pause']) ? $prepared['pause'] : '');
            }

            $prepared['text'] = $text;
            $prepared['marked'] = str_contains($text, 'class="b-mark"');
        }

        // A file to save goes before a page to open.
        $file = $definition->type === 'button' ? ($prepared['file']['url'] ?? null) : null;

        if (is_string($file)) {
            $prepared['link'] = ['href' => $file, 'extra' => ' download'];
        }

        // Pictures beside the rows show one at a time.
        if ($definition->type === 'accordion') {
            $prepared['single'] = $prepared['single'] || $prepared['picture'] !== 'none';
        }

        if ($definition->type === 'podcast') {
            $links = [];

            foreach (['spotify', 'apple', 'youtube'] as $place) {
                $typed = self::dynamic($settings[$place] ?? null, 'text', $context);
                $links[$place] = is_string($typed) ? $typed : '';
            }

            $prepared = [...$prepared, ...PodcastData::of(is_string($prepared['player']) ? $prepared['player'] : '', $links, $prepared['theme'] === 'dark')];
        }

        if ($definition->type === 'hotspot') {
            $prepared['left'] = self::tenths($prepared['x']);
            $prepared['top'] = self::tenths($prepared['y']);
            $prepared['boxed'] = $prepared['title'] !== '' || $prepared['text'] !== '' || $prepared['image'] !== null;
            $said = is_string($settings['label'] ?? null) && $settings['label'] !== '' ? $prepared['label'] : $prepared['title'];
            // What is written on it has to be in its name too.
            $short = $prepared['marker'] === 'text' ? $prepared['short'] : '';
            $names = array_unique(array_filter([$short, $said], fn (mixed $name): bool => is_string($name) && $name !== ''));
            $prepared['named'] = $names === [] ? $prepared['label'] : implode(': ', $names);
        }

        if ($definition->type === 'icon') {
            $file = $settings['image'] ?? null;
            $prepared['moving'] = IconMotion::attributes($prepared);
            $prepared['drawn'] = $prepared['source'] === 'upload' && $prepared['motion'] === 'draw' && is_string($file) ? ($context->drawings[$file] ?? '') : '';
        }

        // The lines of an uploaded drawing, written anew (SvgLines).
        if ($definition->type === 'drawn-line') {
            $file = $settings['image'] ?? null;
            $prepared['drawn'] = $prepared['shape'] === 'own' && is_string($file) ? ($context->drawings[$file] ?? '') : '';
        }

        if ($definition->type === 'logo') {
            $prepared = [...$prepared, ...$this->logo($settings, $prepared, $context)];
        }

        // Its numbers and its words, drawn here (ChartMarkup, CounterMarkup): a template could not count.
        if (in_array($definition->type, ['chart', 'counter', 'rating'], true)) {
            $texts = [];

            foreach ($definition->settings as $setting) {
                if ($setting['type'] === 'text') {
                    $text = $settings[$setting['key']] ?? null;
                    $text = is_string($text) ? self::tokens($text, $context) : self::dynamic($text, 'text', $context);
                    $texts[$setting['key']] = is_string($text) ? $text : '';
                }
            }

            if ($definition->type === 'chart') {
                $prepared['chart'] = ChartMarkup::draw($prepared, $texts, ChartData::points(Value::string($id), $settings, $context), $context->locale, $context->media);
            } elseif ($definition->type === 'counter') {
                $prepared['counter'] = CounterMarkup::counter($prepared, $texts, $context->locale);
            } else {
                $prepared['number'] = CounterMarkup::rating($texts['score'] ?? '', is_string($prepared['stars']) ? $prepared['stars'] : '', $context->locale);
            }
        }

        // Its columns are not known to a template (TableMarkup).
        if ($definition->type === 'table') {
            $prepared['drawn'] = TableMarkup::draw($prepared, Value::string($id), $settings, $context, fn (string $text, bool $links): string => str_replace(
                "\n",
                '<br>',
                self::tokens(InlineMarks::html(Html::escape($text), $links ? TableData::MARKS : array_values(array_diff(TableData::MARKS, ['link']))), $context, escaped: true),
            ));
        }

        if ($definition->type === 'countdown') {
            $prepared['clock'] = CounterMarkup::countdown($prepared, $context->editor);
        }

        if ($definition->type === 'reading-time') {
            // On the canvas of a header there is no page to read: a sample shows.
            $words = $context->page->words;
            $pace = max(1, is_int($prepared['wpm']) ? $prepared['wpm'] : 200);
            $prepared['minutes'] = $words > 0 ? max(1, intdiv($words + intdiv($pace, 2), $pace)) : ($context->editor ? 3 : 0);
            $prepared['text'] = str_replace('{min}', (string) $prepared['minutes'], is_string($prepared['text']) ? $prepared['text'] : '');
        }

        // The film of a slide, in the player of its provider.
        if ($definition->type === 'content-slide') {
            $url = is_string($settings['film'] ?? null) ? $settings['film'] : '';
            $embed = self::embed('youtube', $url) ?? self::embed('vimeo', $url);
            $prepared['embed'] = $embed === null ? null : Html::escape($embed);
        }

        // The edges of a section, drawn in the colour beside it (ShapeDivider).
        if ($definition->type === 'section') {
            $prepared['shape_top_drawn'] = ShapeDivider::draw($prepared, 'top');
            $prepared['shape_bottom_drawn'] = ShapeDivider::draw($prepared, 'bottom');
        }

        // The spots of light behind a box (BoxLights).
        if ($definition->setting('lights') !== null) {
            $prepared['lights_drawn'] = BoxLights::draw($prepared);
        }

        // The film behind a box, by its YouTube link; a file goes before it.
        if ($definition->setting('video_url') !== null) {
            $url = $settings['video_url'] ?? null;
            $tube = self::embed('youtube', is_string($url) ? $url : '');
            $prepared['tube'] = $tube === null ? null : substr($tube, -11);
        }

        if ($definition->type === 'video') {
            $source = $settings['source'] ?? null;
            $url = $settings['url'] ?? null;
            $embed = self::embed(is_string($source) ? $source : '', is_string($url) ? $url : '');
            $start = is_int($settings['start_at'] ?? null) ? max(0, $settings['start_at']) : 0;
            $mute = ($settings['mute'] ?? false) === true;
            $loop = ($settings['loop'] ?? false) === true;

            // Where to start, muted, again and again: as each player takes them.
            if ($embed !== null && $source === 'youtube') {
                $parts = array_filter([$start > 0 ? "start={$start}" : '', $mute ? 'mute=1' : '', $loop ? 'loop=1&playlist='.substr($embed, -11) : '']);
                $embed .= $parts === [] ? '' : '?'.implode('&', $parts);
            } elseif ($embed !== null && $source === 'vimeo') {
                $embed .= ($mute ? '&muted=1' : '').($loop ? '&loop=1' : '').($start > 0 ? "#t={$start}s" : '');
            }

            $prepared['embed'] = $embed === null ? null : Html::escape($embed);

            // A film held upright gets an upright frame, unless another one was chosen.
            if ($prepared['ratio'] === 'auto') {
                $prepared['ratio'] = $embed !== null && ($source === 'tiktok' || $source === 'instagram' || preg_match('/\/(?:shorts|reel)\//', Value::string($url)) === 1) ? '9:16' : '16:9';
            }
        }

        return $prepared;
    }

    /**
     * The picture of an entry, its title and the way to it.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array{kind: string, value: string}>  $data
     * @return array{media: array{url: string, alt: string, width: int|null, height: int|null, srcset: string}, title: string, link: array{href: string, extra: string}|null}|null
     */
    private function picture(array $settings, array $data, RenderContext $context): ?array
    {
        $found = SlideData::picture($settings, $data);
        $media = $found === null ? null : $this->media($found['id'], $context);

        return $found === null || $media === null ? null : ['media' => $media, 'title' => Html::escape($found['title']), 'link' => $this->link(['url' => $found['url']])];
    }

    /** An address on the web, or ''. */
    private static function webAddress(mixed $url): string
    {
        $url = is_string($url) ? trim($url) : '';

        return preg_match('/^https?:\/\/[^\x00-\x20]+$/i', $url) === 1 ? $url : '';
    }

    /** 425 as "42.5": the place of a point, in percent. */
    private static function tenths(mixed $value): string
    {
        $value = is_int($value) ? $value : 0;

        return intdiv($value, 10).($value % 10 === 0 ? '' : '.'.($value % 10));
    }

    /**
     * The logo of the page shown: its own one where there is a rule for it
     * (Logos), a link to the home page unless another address is given, and
     * the name of the site where nothing names it.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $prepared
     * @return array<string, mixed>
     */
    private function logo(array $settings, array $prepared, RenderContext $context): array
    {
        $rule = Logos::pick($settings['logos'] ?? null, $context->page);
        $alt = $prepared['alt'] !== '' ? $prepared['alt'] : Html::escape($context->page->site);
        $link = $rule !== null && $rule['url'] !== '' ? $this->link(['url' => $rule['url']]) : $prepared['link'];
        $logo = ['alt' => $alt, 'link' => $link ?? ['href' => Html::escape($context->prefix.'/'), 'extra' => '']];

        if ($rule === null || ($image = $this->media($rule['image'], $context)) === null) {
            return $logo;
        }

        return [
            ...$logo,
            'image' => $image,
            'image_scrolled' => $rule['scrolled'] === '' ? null : $this->media($rule['scrolled'], $context),
            'image_dark' => $rule['dark'] === '' ? null : $this->media($rule['dark'], $context),
            'alt' => $rule['alt'] !== '' ? Html::escape($rule['alt']) : ($image['alt'] !== '' ? $image['alt'] : $alt),
        ];
    }

    /**
     * Data of the entry named inside a text: {title}, {fields.price}. Only
     * texts and addresses fit; anything unknown stays as it was typed.
     */
    public static function tokens(string $text, RenderContext $context, bool $escaped = false): string
    {
        if ($context->data === [] || ! str_contains($text, '{')) {
            return $text;
        }

        return (string) preg_replace_callback(self::TOKEN, function (array $match) use ($context, $escaped): string {
            $data = $context->data[$match[1]] ?? null;

            if ($data === null || ! in_array($data['kind'], ['text', 'url'], true)) {
                return $match[0];
            }

            return $escaped ? Html::escape($data['value']) : $data['value'];
        }, $text);
    }

    /**
     * A text with signs for bold, links and the like (InlineMarks). They are
     * read before the data is put in: what comes from the entry is only words.
     *
     * @param  array{type: string, marks?: list<string>}  $setting
     * @param  array<string, mixed>  $settings
     */
    private static function marked(string $text, array $setting, array $settings, RenderContext $context): string
    {
        $linked = self::linked(self::dynamic($settings['link'] ?? null, 'link', $context));
        $html = InlineMarks::html(Html::escape(str_replace("\r\n", "\n", $text)), $setting['marks'] ?? [], $linked);
        $html = self::tokens($html, $context, escaped: true);

        return $setting['type'] === 'textarea' ? str_replace("\n", '<br>', $html) : $html;
    }

    private static function linked(mixed $link): bool
    {
        return is_array($link) && is_string($link['url'] ?? null) && Html::safeHref($link['url']) !== null;
    }

    /**
     * A value bound to the entry ({"dynamic": "fields.ugyfel"}) becomes what
     * the setting would hold, if the kinds fit; anything else stays as it is.
     */
    public static function dynamic(mixed $value, string $type, RenderContext $context): mixed
    {
        if (! is_array($value) || ! is_string($value['dynamic'] ?? null)) {
            return $value;
        }

        $data = $context->data[$value['dynamic']] ?? null;

        if ($data === null) {
            return null;
        }

        return match (true) {
            in_array($type, ['text', 'textarea'], true) && in_array($data['kind'], ['text', 'url'], true) => $data['value'],
            $type === 'richtext' && $data['kind'] === 'html' => $data['value'],
            $type === 'richtext' && $data['kind'] === 'text' => $data['value'] === '' ? '' : '<p>'.Html::escape($data['value']).'</p>',
            $type === 'media' && $data['kind'] === 'media' => $data['value'],
            // A field of several pictures: all of them for a gallery, the first for one picture.
            $type === 'media' && $data['kind'] === 'gallery' => explode(',', $data['value'])[0],
            $type === 'gallery' && in_array($data['kind'], ['gallery', 'media'], true) => array_values(array_filter(explode(',', $data['value']))),
            $type === 'link' && $data['kind'] === 'url' => ['url' => $data['value']],
            default => null,
        };
    }

    /** @return array{url: string, alt: string, width: int|null, height: int|null, srcset: string}|null */
    private function media(string $id, RenderContext $context): ?array
    {
        $media = $context->media[$id] ?? null;

        return $media === null ? null : [
            'url' => Html::escape($media['url']),
            'alt' => Html::escape($media['alt']),
            'width' => $media['width'],
            'height' => $media['height'],
            'srcset' => Html::escape($media['srcset']),
        ];
    }

    /** @return array{href: string, extra: string}|null */
    private function link(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $href = is_string($value['url'] ?? null) ? Html::safeHref($value['url']) : null;

        return $href === null ? null : [
            'href' => Html::escape($href),
            'extra' => ($value['target'] ?? null) === '_blank' ? ' target="_blank" rel="noopener"' : '',
        ];
    }

    public static function isId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-z0-9]{4,12}$/', $id) === 1;
    }

    /** Privacy-friendly players: YouTube without cookies, Vimeo without tracking. */
    public static function embed(string $source, string $url): ?string
    {
        if ($source === 'youtube' && preg_match('/(?:youtu\.be\/|[?&]v=|embed\/|shorts\/)([A-Za-z0-9_-]{11})/', $url, $match) === 1) {
            return "https://www.youtube-nocookie.com/embed/{$match[1]}";
        }

        if ($source === 'vimeo' && preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $match) === 1) {
            return "https://player.vimeo.com/video/{$match[1]}?dnt=1";
        }

        if ($source === 'tiktok' && preg_match('/tiktok\.com\/.*\/video\/(\d{5,25})/', $url, $match) === 1) {
            return "https://www.tiktok.com/embed/v2/{$match[1]}";
        }

        // A public video or Reel; the links of the "share" button lead there only after a redirect.
        if ($source === 'facebook' && preg_match('/facebook\.com\/(reel\/[0-9]+|watch\/?\?v=[0-9]+|[A-Za-z0-9.-]+\/videos\/(?:[A-Za-z0-9%._-]+\/)?[0-9]+)/', $url, $match) === 1) {
            return 'https://www.facebook.com/plugins/video.php?href='.rawurlencode("https://www.facebook.com/{$match[1]}").'&show_text=false';
        }

        if ($source === 'instagram' && preg_match('/instagram\.com\/(?:[A-Za-z0-9._]+\/)?(p|reels?|tv)\/([A-Za-z0-9_-]{5,40})/', $url, $match) === 1) {
            return 'https://www.instagram.com/'.($match[1] === 'p' ? 'p' : 'reel')."/{$match[2]}/embed/";
        }

        return null;
    }

    /** @param array<string, mixed> $node */
    private function attributes(array $node, ElementDefinition $definition, RenderContext $context, string $tag): string
    {
        $id = Value::string($node['id'] ?? '');
        $html = '';
        $cssId = $node['cssId'] ?? null;

        if (is_string($cssId) && Html::isCssId($cssId)) {
            $html .= " id=\"{$cssId}\"";
        }

        $classes = '';

        foreach (is_array($node['classes'] ?? null) ? $node['classes'] : [] as $class) {
            $name = is_string($class) ? ($context->classes[$class] ?? null) : null;
            $classes .= $name !== null && preg_match('/^[a-z][a-z0-9-]{0,59}$/', $name) === 1 ? " c-{$name}" : '';
        }

        $html .= " class=\"b-{$definition->type} e-{$id}{$classes}\"";

        foreach (is_array($node['attributes'] ?? null) ? $node['attributes'] : [] as $attribute) {
            $name = is_array($attribute) ? ($attribute['name'] ?? null) : null;
            $attribute = is_array($attribute) ? $attribute : [];

            if (is_string($name) && Html::isAttributeName($name)) {
                $value = $attribute['value'] ?? null;
                $html .= ' '.$name.'="'.Html::escape(is_string($value) ? $value : '').'"';
            }
        }

        // Its name, role and the like for assistive technology (D-138).
        $html .= Accessibility::attributes($node['a11y'] ?? null, $definition->a11y, $tag);
        // How it comes in on scrolling (M12.4).
        $html .= Animation::attributes($node['animation'] ?? null);

        return $context->editor ? $html." data-bid=\"{$id}\"".(Conditions::clean($node['conditions'] ?? null) !== [] ? ' data-conditional' : '') : $html;
    }
}
