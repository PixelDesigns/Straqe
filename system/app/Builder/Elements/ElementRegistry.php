<?php

declare(strict_types=1);

namespace App\Builder\Elements;

use App\Builder\Rendering\TemplateRenderer;
use App\Core\Language\LocalizedText;
use App\Core\System\Value;

/**
 * The element types: the built-in ones in the order of
 * resources/builder/elements/order.json, then the site's own elements
 * (site/components/{key}), sorted by key.
 */
final class ElementRegistry
{
    private const string KEY = '/^[a-z][a-z0-9-]{1,39}$/';

    private const array SETTING_TYPES = ['text', 'textarea', 'richtext', 'code', 'list', 'select', 'toggle', 'number', 'color', 'media', 'gallery', 'link', 'icon'];

    /** @var array<string, ElementDefinition>|null */
    private ?array $elements = null;

    /** The language the site elements' names were read in: the reader's is known only after something may have asked. */
    private string $locale = '';

    /** @var list<string> */
    private array $problems = [];

    public function __construct(
        private readonly string $folder,
        private readonly ?string $siteFolder = null,
        private readonly ?TemplateRenderer $templates = null,
    ) {}

    /** @return array<string, ElementDefinition> the site's own elements */
    public function site(): array
    {
        return array_filter($this->all(), fn (ElementDefinition $element): bool => $element->site);
    }

    /** @return list<string> what is wrong with the site's own elements, in the reader's language */
    public function problems(): array
    {
        $this->all();

        return $this->problems;
    }

    public function find(string $type): ?ElementDefinition
    {
        $known = $this->elements[$type] ?? null;

        // Only the names of the site's own elements depend on the language.
        return $known !== null && ! $known->site ? $known : ($this->all()[$type] ?? null);
    }

    /** @return array<string, ElementDefinition> */
    public function all(): array
    {
        if ($this->elements === null || $this->locale !== app()->getLocale()) {
            $this->locale = app()->getLocale();
            $this->problems = [];
            $this->elements = [];
            /** @var list<string> $order */
            $order = json_decode((string) file_get_contents("{$this->folder}/order.json"), true, flags: JSON_THROW_ON_ERROR);

            foreach ($order as $type) {
                $folder = "{$this->folder}/{$type}";
                /** @var array<string, mixed> $json */
                $json = json_decode((string) file_get_contents("{$folder}/element.json"), true, flags: JSON_THROW_ON_ERROR);
                $this->elements[$type] = ElementDefinition::fromFiles(
                    $json,
                    (string) file_get_contents("{$folder}/template.liquid"),
                    is_file("{$folder}/style.css") ? (string) file_get_contents("{$folder}/style.css") : '',
                );
            }

            $this->loadSite();
        }

        return $this->elements ?? [];
    }

    private function loadSite(): void
    {
        $folders = $this->siteFolder !== null && is_dir($this->siteFolder) ? glob("{$this->siteFolder}/*", GLOB_ONLYDIR) : [];

        foreach ($folders === false ? [] : $folders as $folder) {
            $key = basename($folder);
            $problem = $this->siteProblem($key, $folder);

            if ($problem !== null) {
                $this->problems[] = (string) __('builder.site_elements.problem', ['key' => $key, 'problem' => $problem]);

                continue;
            }

            /** @var array<string, mixed> $json */
            $json = json_decode((string) file_get_contents("{$folder}/component.json"), true);
            // The names in the reader's language; the defaults stay by language, the page picks (BlockRenderer).
            $json['label'] = LocalizedText::of($json['label']);
            $json['settings'] = array_map(
                fn (array $setting): array => isset($setting['label']) ? [...$setting, 'label' => LocalizedText::of($setting['label'])] : $setting,
                is_array($json['settings'] ?? null) ? array_values(array_filter($json['settings'], is_array(...))) : [],
            );
            $this->elements[$key] = ElementDefinition::fromFiles(
                [
                    'type' => $key,
                    'group' => 'site',
                    'icon' => 'site',
                    'nestable' => false,
                    'tags' => ['div'],
                    'defaultTag' => Value::array($json['tags'] ?? null)[0] ?? 'div',
                    'settings' => [],
                    ...$json,
                    'site' => true,
                ],
                (string) file_get_contents("{$folder}/template.liquid"),
                is_file("{$folder}/style.css") ? (string) file_get_contents("{$folder}/style.css") : '',
            );
        }
    }

    /** Why a folder of site/components is not a usable element, or null. */
    private function siteProblem(string $key, string $folder): ?string
    {
        if (preg_match(self::KEY, $key) !== 1) {
            return (string) __('builder.site_elements.bad_key');
        }

        if (isset($this->elements[$key])) {
            return (string) __('builder.site_elements.taken');
        }

        if (! is_file("{$folder}/component.json") || ! is_file("{$folder}/template.liquid")) {
            return (string) __('builder.site_elements.missing_files');
        }

        $json = json_decode((string) file_get_contents("{$folder}/component.json"), true);

        if (! is_array($json) || ! LocalizedText::isValid($json['label'] ?? null)) {
            return (string) __('builder.site_elements.bad_json');
        }

        foreach (['type', 'group', 'icon', 'site', 'embeds'] as $reserved) {
            if (array_key_exists($reserved, $json)) {
                return (string) __('builder.site_elements.reserved', ['name' => $reserved]);
            }
        }

        if (isset($json['tags']) && (! is_array($json['tags']) || $json['tags'] === [] || array_filter($json['tags'], fn (mixed $tag): bool => ! is_string($tag) || preg_match('/^[a-z][a-z0-9]{0,9}$/', $tag) !== 1) !== [])) {
            return (string) __('builder.site_elements.bad_tags');
        }

        foreach (is_array($json['settings'] ?? []) ? $json['settings'] ?? [] : ['x'] as $setting) {
            if (! is_array($setting) || ! is_string($setting['key'] ?? null) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $setting['key']) !== 1
                || ! in_array($setting['type'] ?? null, self::SETTING_TYPES, true)
                || (($setting['type'] === 'select') && (! is_array($setting['options'] ?? null) || $setting['options'] === [] || array_filter($setting['options'], is_string(...)) !== $setting['options']))) {
                return (string) __('builder.site_elements.bad_setting', ['key' => is_array($setting) && is_string($setting['key'] ?? null) ? $setting['key'] : '?']);
            }
        }

        $syntax = $this->templates?->problem((string) file_get_contents("{$folder}/template.liquid"));

        return $syntax === null ? null : (string) __('builder.site_elements.bad_template', ['error' => $syntax]);
    }
}
