<?php

declare(strict_types=1);

namespace App\Builder\Elements;

use App\Builder\Rendering\Accessibility;
use App\Core\System\Value;

/**
 * One kind of element: its settings, its Liquid template and its default CSS,
 * read from resources/builder/elements/{type}. The JS side reads the same files.
 */
final readonly class ElementDefinition
{
    /**
     * @param  list<string>  $tags
     * @param  list<array{key: string, type: string, options?: list<string>, accept?: list<string>, to?: list<string>, source?: string, label?: string, client?: bool, panel?: string, marks?: list<string>, default?: mixed}>  $settings
     */
    public function __construct(
        public string $type,
        public string $group,
        public string $icon,
        public bool $nestable,
        public array $tags,
        public string $defaultTag,
        public array $settings,
        public bool $developerOnly,
        public string $template,
        public string $css,
        /** Key of the setting whose entry gives the children (global section), or null. */
        public ?string $embeds = null,
        /** One of the site's own elements (site/components). */
        public bool $site = false,
        /** Its name in the builder; the built-in ones are named by the language file. */
        public ?string $label = null,
        /** Repeats its children for every entry of its query (the list element). */
        public bool $loop = false,
        /** Key of the setting bound to a repeater field: the children repeat for its rows. */
        public ?string $rows = null,
        /** @var list<string> What it can tell assistive technology beside its content (Accessibility::OPTIONS). */
        public array $a11y = [],
        /** Its children are slides, typed by hand or made from data (SlideData). */
        public bool $slides = false,
        /** What it shows may come from the entries of its query, without children (a chart). */
        public bool $feeds = false,
        /** The type of its items (an accordion's rows): they know what is set on it (RenderContext::$up). */
        public ?string $item = null,
        /** @var list<array{key: string, selector: string}> Its pieces with a style of their own (D-174); "&" is the element. */
        public array $parts = [],
    ) {}

    /**
     * What the builder in the browser needs of one of the site's own elements.
     *
     * @return array<string, mixed>
     */
    public function toBuilder(): array
    {
        return [
            'type' => $this->type,
            'group' => $this->group,
            'icon' => $this->icon,
            'label' => $this->label,
            'nestable' => $this->nestable,
            'tags' => $this->tags,
            'defaultTag' => $this->defaultTag,
            'settings' => $this->settings,
            'developerOnly' => $this->developerOnly,
            'template' => $this->template,
            'css' => $this->css,
        ];
    }

    /** @param array<string, mixed> $json */
    public static function fromFiles(array $json, string $template, string $css): self
    {
        /** @var list<string> $tags */
        $tags = $json['tags'];
        /** @var list<array{key: string, type: string, options?: list<string>, accept?: list<string>, to?: list<string>, source?: string, label?: string, client?: bool, panel?: string, marks?: list<string>, default?: mixed}> $settings */
        $settings = $json['settings'];

        return new self(
            Value::string($json['type']),
            Value::string($json['group']),
            Value::string($json['icon']),
            (bool) $json['nestable'],
            $tags,
            Value::string($json['defaultTag']),
            $settings,
            (bool) ($json['developerOnly'] ?? false),
            // The newline at the end of the file is not part of the HTML.
            rtrim($template, "\n"),
            trim($css),
            is_string($json['embeds'] ?? null) ? $json['embeds'] : null,
            ($json['site'] ?? false) === true,
            is_string($json['label'] ?? null) ? $json['label'] : null,
            ($json['loop'] ?? false) === true,
            is_string($json['rows'] ?? null) ? $json['rows'] : null,
            array_values(array_intersect(Accessibility::OPTIONS, Value::strings($json['a11y'] ?? null))),
            ($json['slides'] ?? false) === true,
            ($json['feeds'] ?? false) === true,
            is_string($json['item'] ?? null) ? $json['item'] : null,
            array_values(array_filter(is_array($json['parts'] ?? null) ? $json['parts'] : [], fn (mixed $part): bool => is_array($part) && is_string($part['key'] ?? null) && is_string($part['selector'] ?? null))),
        );
    }

    /** @return array{key: string, type: string, options?: list<string>, accept?: list<string>, to?: list<string>, label?: string, client?: bool, panel?: string, marks?: list<string>, default?: mixed}|null */
    public function setting(string $key): ?array
    {
        foreach ($this->settings as $setting) {
            if ($setting['key'] === $key) {
                return $setting;
            }
        }

        return null;
    }
}
