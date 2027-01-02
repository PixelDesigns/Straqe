<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Elements\ElementDefinition;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Elements\Icons;
use App\Builder\Models\StyleClass;
use App\Builder\Rendering\Accessibility;
use App\Builder\Rendering\Animation;
use App\Builder\Rendering\ChartData;
use App\Builder\Rendering\Conditions;
use App\Builder\Rendering\Html;
use App\Builder\Rendering\Logos;
use App\Builder\Rendering\SlideData;
use App\Builder\Rendering\TableData;
use App\Builder\Styles\StyleCatalog;
use App\Builder\Styles\StyleValue;
use App\Builder\Templates\DynamicData;
use App\Builder\Templates\QueryRunner;
use App\Content\Fields\HtmlCleaner;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\System\Value;
use App\Media\Models\Media;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Checks an element tree sent by the browser and returns it in the stored
 * form: unknown keys dropped, HTML cleaned, every style value checked.
 * A value that would be dropped silently is reported instead, so the
 * developer sees why a style does not appear.
 */
final class BlockValidator
{
    /** Setting types that can show a value of the entry (DynamicData). */
    private const array DYNAMIC_TYPES = ['text', 'textarea', 'richtext', 'media', 'gallery', 'link', 'rows'];

    /** As many pictures as a gallery may hold. */
    public const int MAX_GALLERY = 100;

    public const int MAX_ELEMENTS = 3000;

    private const int MAX_DEPTH = 30;

    private const array LIMITS = ['text' => 2000, 'textarea' => 20000, 'richtext' => 200000, 'code' => 100000, 'css' => 20000, 'js' => 100000];

    /** Form controls in the HTML of the Code element, and their attributes. */
    private const array CONTROLS = [
        'form' => ['autocomplete', 'novalidate'],
        'label' => ['for'],
        'button' => ['type', 'name', 'value', 'disabled'],
        'input' => ['type', 'name', 'value', 'placeholder', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'checked', 'disabled', 'readonly', 'required', 'autocomplete', 'inputmode'],
        'select' => ['name', 'multiple', 'disabled', 'required'],
        'optgroup' => ['label', 'disabled'],
        'option' => ['value', 'label', 'selected', 'disabled'],
        'textarea' => ['name', 'rows', 'cols', 'placeholder', 'maxlength', 'disabled', 'readonly', 'required'],
        'fieldset' => ['disabled'],
        'legend' => [],
        'output' => ['for', 'name'],
        'progress' => ['value', 'max'],
        'meter' => ['value', 'min', 'max', 'low', 'high', 'optimum'],
        'dialog' => [],
    ];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, true> */
    private array $ids = [];

    /** @var list<string> */
    private array $mediaIds = [];

    /** @var list<string> the global classes that exist, unknown ones are dropped */
    private array $classIds = [];

    public function __construct(
        private readonly ElementRegistry $elements,
        private readonly StyleCatalog $catalog,
        private readonly HtmlCleaner $cleaner,
    ) {}

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validate(mixed $tree): array
    {
        $this->problems = [];
        $this->ids = [];
        $this->mediaIds = [];
        $this->classIds = Value::strings(StyleClass::query()->pluck('id')->all());

        $nodes = $this->nodes(is_array($tree) ? $tree : [], 0);

        if (count($this->ids) > self::MAX_ELEMENTS) {
            $this->problems[] = __('builder.errors.too_many', ['max' => self::MAX_ELEMENTS]);
        }

        if ($this->problems !== []) {
            throw ValidationException::withMessages(['blocks' => array_values(array_unique($this->problems))]);
        }

        // Files deleted in the meantime are left out, like in the fields.
        /** @var list<string> $existing */
        $existing = Media::query()->whereKey(array_unique($this->mediaIds))->pluck('id')->all();

        return $this->dropMissingMedia($nodes, $existing);
    }

    /**
     * @param  array<mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    private function nodes(array $nodes, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            $this->problems[] = __('builder.errors.too_deep', ['max' => self::MAX_DEPTH]);

            return [];
        }

        $clean = [];

        foreach (array_values($nodes) as $node) {
            if (is_array($node)) {
                $clean[] = $this->node($node, $depth);
            }
        }

        return array_values(array_filter($clean));
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private function node(array $node, int $depth): ?array
    {
        $id = $node['id'] ?? null;
        $definition = $this->elements->find(is_string($node['type'] ?? null) ? $node['type'] : '');

        if (! is_string($id) || preg_match('/^[a-z0-9]{4,12}$/', $id) !== 1 || isset($this->ids[$id])) {
            $this->problems[] = __('builder.errors.bad_id');

            return null;
        }

        if ($definition === null) {
            $this->problems[] = __('builder.errors.unknown_type', ['type' => Value::string($node['type'] ?? '')]);

            return null;
        }

        $this->ids[$id] = true;
        $label = is_string($node['label'] ?? null) ? mb_substr(trim($node['label']), 0, 60) : '';
        $name = $label !== '' ? $label : $definition->type;
        $clean = ['id' => $id, 'type' => $definition->type];

        if ($label !== '') {
            $clean['label'] = $label;
        }

        // Locked for clients (ClientTree); only true is kept.
        if (($node['locked'] ?? false) === true) {
            $clean['locked'] = true;
        }

        if (is_string($node['tag'] ?? null) && in_array($node['tag'], $definition->tags, true) && $node['tag'] !== $definition->defaultTag) {
            $clean['tag'] = $node['tag'];
        }

        $classes = array_values(array_unique(array_filter(is_array($node['classes'] ?? null) ? $node['classes'] : [], fn (mixed $id): bool => is_string($id) && in_array($id, $this->classIds, true))));

        if ($classes !== []) {
            $clean['classes'] = $classes;
        }

        $clean['settings'] = (object) $this->settings($definition, is_array($node['settings'] ?? null) ? $node['settings'] : [], $name);
        $clean['style'] = (object) $this->style(is_array($node['style'] ?? null) ? $node['style'] : [], $name, $definition->parts);
        $this->extras($clean, $node, $name);
        $conditions = Conditions::clean($node['conditions'] ?? null);

        if ($conditions !== []) {
            $clean['conditions'] = $conditions;
        }

        $animation = Animation::clean($node['animation'] ?? null);

        if ($animation !== null) {
            $clean['animation'] = $animation;
        }

        // Its name, role and the like for assistive technology: only what the element type offers.
        $a11y = Accessibility::clean($node['a11y'] ?? null, $definition->a11y);

        if ($a11y !== []) {
            $clean['a11y'] = $a11y;
        }

        if ($definition->nestable) {
            $clean['children'] = $this->nodes(is_array($node['children'] ?? null) ? $node['children'] : [], $depth + 1);
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, mixed>
     */
    private function settings(ElementDefinition $definition, array $values, string $name): array
    {
        $clean = [];

        foreach ($definition->settings as $setting) {
            $value = $values[$setting['key']] ?? null;

            if ($value === null) {
                continue;
            }

            // Bound to the entry in a template: the key is kept, the value comes when drawn.
            if (is_array($value) && array_key_exists('dynamic', $value)) {
                if (in_array($setting['type'], self::DYNAMIC_TYPES, true) && is_string($value['dynamic']) && preg_match(DynamicData::KEY, $value['dynamic']) === 1) {
                    $clean[$setting['key']] = ['dynamic' => $value['dynamic']];
                }

                continue;
            }

            $limit = self::LIMITS[$setting['type']] ?? 0;

            if ($limit > 0 && (! is_string($value) || mb_strlen($value) > $limit)) {
                $this->problems[] = __('builder.errors.too_long', ['element' => $name]);

                continue;
            }

            $normalized = match ($setting['type']) {
                'text', 'textarea' => $value,
                'richtext' => $this->cleaner->clean(Value::string($value)),
                'code' => $this->code(Value::string($value)),
                'css' => $this->css(Value::string($value), $name),
                'js' => $this->script(Value::string($value), $name),
                'list' => is_array($value) ? array_slice(array_values(array_map(fn (mixed $item): string => mb_substr((string) $item, 0, 2000), array_filter($value, is_string(...)))), 0, 200) : null,
                'select' => is_string($value) && in_array($value, $setting['options'] ?? [], true) ? $value : null,
                'toggle' => is_bool($value) ? $value : null,
                'number' => self::number($value, $setting),
                // A folder of the media library (a gallery can show what is in it).
                'folder' => is_string($value) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1 ? $value : null,
                // A colour as the Style panel takes it: #hex, a function, a variable of the design.
                'color' => is_string($value) && StyleValue::isValid(['name' => 'color', 'group' => '', 'kind' => 'color'], trim($value)) ? trim($value) : null,
                'icon' => is_string($value) && Icons::has($value) ? $value : null,
                'media' => is_string($value) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1 ? $this->rememberMedia($value) : null,
                // Several files, in the order they show.
                'gallery' => is_array($value) ? array_map($this->rememberMedia(...), array_slice(array_values(array_unique(array_filter($value, fn (mixed $id): bool => is_string($id) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $id) === 1))), 0, self::MAX_GALLERY)) : null,
                'link' => $this->link($value),
                // The logos of certain pages (Logos), their files remembered like any other.
                'logos' => $this->logos($value),
                // The rows of a chart, with the pictures before them.
                'points' => $this->points($value),
                'table' => TableData::store($value),
                'fields' => TableData::storeFields($value),
                'entry' => is_string($value) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1 ? $this->rememberEntry($value, $setting['to'] ?? []) : null,
                // What fills in a part of a slide: a key of the data, or nothing.
                'slot' => is_string($value) && ($value === SlideData::NONE || $value === 'image' || preg_match(DynamicData::KEY, $value) === 1) ? $value : null,
                'query' => is_array($value) ? self::query($value) : null,
                // Content types, by key: one whose module is off is passed over when drawn.
                'types' => is_array($value) ? array_slice(array_values(array_unique(array_filter($value, fn (mixed $key): bool => is_string($key) && preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $key) === 1))), 0, 50) : null,
                'menu' => is_string($value) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $value) === 1 ? $value : null,
                // A form's id, or a page of a module ("checkout" of the shop-page embed).
                'embed' => is_string($value) && preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $value) === 1 ? $value : null,
                default => null,
            };

            if ($normalized !== null) {
                $clean[$setting['key']] = $normalized;
            }
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $style
     * @param  list<array{key: string, selector: string}>  $parts  the pieces of the element with styles of their own
     * @return array<string, array<string, string>>
     */
    private function style(array $style, string $name, array $parts): array
    {
        $properties = $this->catalog->properties();
        $clean = [];

        foreach ($this->catalog->keysOf($parts) as $key) {
            $values = $style[$key] ?? null;

            if (! is_array($values)) {
                continue;
            }

            foreach ($values as $property => $value) {
                $value = is_string($value) ? trim($value) : '';

                if ($value === '') {
                    continue;
                }

                if (! isset($properties[$property]) || ! StyleValue::isValid($properties[$property], $value)) {
                    $this->problems[] = __('builder.errors.bad_style', ['element' => $name, 'property' => (string) $property, 'value' => mb_substr($value, 0, 60)]);

                    continue;
                }

                if (str_starts_with($value, 'media:')) {
                    $this->rememberMedia(substr($value, 6));
                }

                $clean[$key][(string) $property] = $value;
            }
        }

        return $clean;
    }

    /**
     * CSS id, custom attributes and custom CSS.
     *
     * @param  array<string, mixed>  $clean
     * @param  array<mixed>  $node
     */
    private function extras(array &$clean, array $node, string $name): void
    {
        $cssId = $node['cssId'] ?? '';

        if (is_string($cssId) && $cssId !== '') {
            Html::isCssId($cssId) ? $clean['cssId'] = $cssId : $this->problems[] = __('builder.errors.bad_css_id', ['element' => $name]);
        }

        $attributes = [];

        foreach (array_slice(is_array($node['attributes'] ?? null) ? $node['attributes'] : [], 0, 20) as $attribute) {
            $attributeName = is_array($attribute) ? ($attribute['name'] ?? '') : '';

            if (! is_string($attributeName) || $attributeName === '') {
                continue;
            }

            if (! Html::isAttributeName($attributeName)) {
                $this->problems[] = __('builder.errors.bad_attribute', ['element' => $name, 'name' => mb_substr($attributeName, 0, 40)]);

                continue;
            }

            $attributes[] = ['name' => $attributeName, 'value' => mb_substr(is_string($attribute['value'] ?? null) ? $attribute['value'] : '', 0, 500)];
        }

        if ($attributes !== []) {
            $clean['attributes'] = $attributes;
        }

        $css = $node['css'] ?? '';

        if (is_string($css) && trim($css) !== '') {
            StyleValue::isSafeCss($css) ? $clean['css'] = $css : $this->problems[] = __('builder.errors.bad_css', ['element' => $name]);
        }
    }

    /** @return list<array{image: string, scrolled: string, dark: string, alt: string, url: string, pages: list<string>, below: bool, types: list<string>}>|null */
    private function logos(mixed $value): ?array
    {
        array_map($this->rememberMedia(...), Logos::mediaIds($value));

        return ($rules = Logos::clean($value)) === [] ? null : $rules;
    }

    /** @return list<array<string, string>>|null */
    private function points(mixed $value): ?array
    {
        array_map($this->rememberMedia(...), ChartData::mediaIds($value));

        return ChartData::store($value);
    }

    /** @return array{url: string, target: string}|null */
    private function link(mixed $value): ?array
    {
        if (! is_array($value) || ! is_string($value['url'] ?? null) || trim($value['url']) === '') {
            return null;
        }

        return [
            'url' => mb_substr(trim($value['url']), 0, 2000),
            'target' => ($value['target'] ?? null) === '_blank' ? '_blank' : '_self',
        ];
    }

    /** HTML of the developer, without anything that could run (spec 10). */
    private function code(string $html): string
    {
        // The names a script looks for; those the system's own scripts and the builder read are not for others.
        preg_match_all('/\s((?:data|aria)-[a-z0-9_-]{1,60})(?=[\s=>\/])/i', $html, $names);
        $names = array_filter(array_unique(array_map(strtolower(...), $names[1])), fn (string $name): bool => preg_match('/^data-(?:cms|bid)/', $name) !== 1);
        $config = (new HtmlSanitizerConfig)->allowSafeElements();

        // What a calculator or a small game is made of: harmless without a script, and a form without an address goes nowhere else.
        foreach (self::CONTROLS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        foreach (['class', 'id', 'tabindex', 'hidden', ...$names] as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }

        return trim((new HtmlSanitizer($config->allowRelativeLinks()->allowRelativeMedias()->withMaxInputLength(-1)))->sanitize($html));
    }

    private function css(string $css, string $name): ?string
    {
        if (StyleValue::isSafeCss($css)) {
            return trim($css);
        }

        $this->problems[] = __('builder.errors.bad_css', ['element' => $name]);

        return null;
    }

    private function script(string $script, string $name): ?string
    {
        $clean = ElementCode::clean($script);

        if ($clean === null) {
            $this->problems[] = __('builder.errors.bad_script', ['element' => $name]);
        }

        return $clean;
    }

    /**
     * A whole number between the bounds of its setting ("min", "max").
     *
     * @param  array<string, mixed>  $setting
     */
    public static function number(mixed $value, array $setting): ?int
    {
        if (! is_int($value) && ! (is_string($value) && preg_match('/^-?[0-9]{1,9}$/', $value) === 1)) {
            return null;
        }

        $min = is_int($setting['min'] ?? null) ? $setting['min'] : 0;
        $max = is_int($setting['max'] ?? null) ? $setting['max'] : 1_000_000;

        return max($min, min($max, (int) $value));
    }

    /**
     * What a list element lists (QueryRunner): a content type or this page's
     * entries, an order, how many, page numbers, terms; and only where set:
     * a "load more" button, without the entry shown, related ones, picked
     * entries, filters and an order by an indexed field.
     *
     * @param  array<mixed>  $value
     * @return array<string, mixed>|null
     */
    private static function query(array $value): ?array
    {
        $source = $value['source'] ?? null;

        if (! is_string($source) || preg_match('/^(current|[a-z][a-z0-9_-]{0,39})$/', $source) !== 1) {
            return null;
        }

        $terms = array_values(array_unique(array_filter(is_array($value['terms'] ?? null) ? $value['terms'] : [], fn (mixed $id): bool => is_string($id) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $id) === 1)));
        $query = [
            'source' => $source,
            'order' => in_array($value['order'] ?? null, QueryRunner::ORDERS, true) ? (string) $value['order'] : 'newest',
            'limit' => max(1, min(QueryRunner::MAX_LIMIT, is_numeric($value['limit'] ?? null) ? (int) $value['limit'] : 10)),
            'paginate' => ($value['paginate'] ?? false) === true,
        ];

        if ($terms !== []) {
            $query['terms'] = array_slice($terms, 0, 20);
        }

        foreach (['more', 'exclude_current', 'related'] as $flag) {
            if (($value[$flag] ?? false) === true && ($flag !== 'more' || $query['paginate'])) {
                $query[$flag] = true;
            }
        }

        $picked = array_values(array_unique(array_filter(is_array($value['pick'] ?? null) ? $value['pick'] : [], fn (mixed $id): bool => is_string($id) && preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $id) === 1)));

        if ($picked !== []) {
            $query['pick'] = array_slice($picked, 0, QueryRunner::MAX_PICKED);
        }

        $field = '/^[a-z][a-z0-9_]{0,39}(\.[a-z][a-z0-9_]{0,39}){0,3}$/';
        $filters = [];

        foreach (is_array($value['filters'] ?? null) ? $value['filters'] : [] as $filter) {
            if (is_array($filter) && is_string($filter['field'] ?? null) && preg_match($field, $filter['field']) === 1 && is_scalar($filter['value'] ?? null) && trim((string) $filter['value']) !== '') {
                $filters[] = [
                    'field' => $filter['field'],
                    'op' => in_array($filter['op'] ?? null, QueryRunner::OPERATORS, true) ? (string) $filter['op'] : 'is',
                    'value' => mb_substr(trim((string) $filter['value']), 0, 100),
                ];
            }
        }

        if ($filters !== []) {
            $query['filters'] = array_slice($filters, 0, QueryRunner::MAX_FILTERS);
        }

        // An order that needs something the query does not have falls back to the newest.
        if (in_array($query['order'], ['field', 'field_desc'], true)) {
            if (is_string($value['order_field'] ?? null) && preg_match($field, $value['order_field']) === 1) {
                $query['order_field'] = $value['order_field'];
            } else {
                $query['order'] = 'newest';
            }
        }

        if ($query['order'] === 'picked' && $picked === []) {
            $query['order'] = 'newest';
        }

        return $query;
    }

    /** @param list<string> $types */
    private function rememberEntry(string $id, array $types): ?string
    {
        // Loops (a global section showing itself) are stopped when drawing.
        return Entry::query()->whereKey($id)->whereIn('type', $types)->whereNot('status', EntryStatus::Trash)->exists() ? $id : null;
    }

    private function rememberMedia(string $id): string
    {
        $this->mediaIds[] = $id;

        return $id;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<string>  $existing
     * @return list<array<string, mixed>>
     */
    private function dropMissingMedia(array $nodes, array $existing): array
    {
        foreach ($nodes as &$node) {
            /** @var array<string, mixed> $settings */
            $settings = (array) $node['settings'];

            $definition = $this->elements->find(Value::string($node['type']));

            foreach ($definition === null ? [] : $definition->settings as $setting) {
                $value = $settings[$setting['key']] ?? null;

                if ($setting['type'] === 'media' && is_string($value) && ! in_array($value, $existing, true)) {
                    unset($settings[$setting['key']]);
                }

                if ($setting['type'] === 'logos' && is_array($value)) {
                    $settings[$setting['key']] = array_values(array_map(
                        fn (array $rule): array => in_array($rule['scrolled'], $existing, true) ? $rule : [...$rule, 'scrolled' => ''],
                        array_filter(Logos::clean($value), fn (array $rule): bool => in_array($rule['image'], $existing, true)),
                    ));
                }

                if ($setting['type'] === 'points' && is_array($value)) {
                    $settings[$setting['key']] = array_map(fn (mixed $point): mixed => is_array($point) && isset($point['image']) && ! in_array($point['image'], $existing, true) ? array_diff_key($point, ['image' => true]) : $point, $value);
                }

                // A gallery bound to a field ({"dynamic": …}) holds no files of its own.
                if ($setting['type'] === 'gallery' && is_array($value) && array_is_list($value)) {
                    $settings[$setting['key']] = array_values(array_filter($value, fn (mixed $id): bool => in_array($id, $existing, true)));
                }
            }

            $node['settings'] = (object) $settings;

            /** @var array<string, array<string, string>> $style */
            $style = (array) $node['style'];

            foreach ($style as $key => $values) {
                $image = $values['background-image'] ?? null;

                if ($image !== null && str_starts_with($image, 'media:') && ! in_array(substr($image, 6), $existing, true)) {
                    unset($style[$key]['background-image']);
                }
            }

            $node['style'] = (object) array_filter($style);

            if (isset($node['children']) && is_array($node['children'])) {
                /** @var list<array<string, mixed>> $children */
                $children = $node['children'];
                $node['children'] = $this->dropMissingMedia($children, $existing);
            }
        }

        return $nodes;
    }
}
