<?php

declare(strict_types=1);

namespace App\Builder\Design;

use App\Builder\Dark\DarkMode;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Models\StyleClass;
use App\Builder\Styles\StyleCatalog;
use App\Builder\Styles\StyleValue;
use App\Core\Settings\Settings;
use App\Core\System\Layout;
use App\Core\System\Value;
use App\Media\Library\MediaStorage;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use Illuminate\Validation\ValidationException;

/**
 * Colors, variables, fonts and base styles of the site (docs/BUILDER.md 5).
 * Stored as a setting; until it is first saved, site/design/design.json is
 * the starting point, so a site can bring its own.
 */
final readonly class DesignSystem
{
    public const string SETTING = 'builder.design';

    private const array EMPTY = ['colors' => [], 'variables' => [], 'fonts' => [], 'base' => [], 'elements' => [], 'widths' => [], 'motion' => [], 'dark' => []];

    /** Spacing, font sizes and the rest: the builder offers each where it fits. */
    public const array GROUPS = ['spacing', 'size', 'other'];

    public function __construct(
        private Settings $settings,
        private StyleCatalog $catalog,
        private DesignCompiler $compiler,
        private MediaStorage $storage,
        private ElementRegistry $elements,
    ) {}

    /** @return array{colors: list<array<string, mixed>>, variables: list<array<string, mixed>>, fonts: list<array<string, mixed>>, base: array<string, mixed>, elements: array<string, mixed>, widths: array<string, mixed>, motion: array<string, mixed>, dark: array<string, mixed>} */
    public function get(): array
    {
        $stored = $this->settings->get(self::SETTING);

        if (! is_array($stored)) {
            $path = config()->string('cms.site_path');
            $file = Layout::path($path).'/design/design.json';
            $stored = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        }

        /** @var array{colors: list<array<string, mixed>>, variables: list<array<string, mixed>>, fonts: list<array<string, mixed>>, base: array<string, mixed>, elements: array<string, mixed>, widths: array<string, mixed>, motion: array<string, mixed>, dark: array<string, mixed>} $design */
        $design = [...self::EMPTY, ...array_intersect_key(is_array($stored) ? $stored : [], self::EMPTY)];

        // Saved before the groups: told by the name (space-80-40, heading-48-32).
        foreach ($design['variables'] as $index => $variable) {
            if (! in_array($variable['group'] ?? null, self::GROUPS, true)) {
                $design['variables'][$index]['group'] = self::groupOf(Value::string($variable['key'] ?? ''));
            }
        }

        return $design;
    }

    /**
     * What a new site starts with: the system's own fonts, Straqe Text for the
     * text and Straqe Sans for the headings. A site that has a design already
     * (saved, or in its site folder) keeps it.
     */
    public function startNewSite(): void
    {
        if ($this->get() !== self::EMPTY) {
            return;
        }

        $fonts = $this->catalog->fonts();
        $font = fn (string $key, string $builtin): array => ['key' => $key, 'label' => $fonts[$builtin]['family'], 'family' => $fonts[$builtin]['family'], 'fallback' => $fonts[$builtin]['fallback'], 'files' => [], 'builtin' => $builtin];
        $base = ['body' => ['base' => ['font-family' => 'var(--font-text)']]];

        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $heading) {
            $base[$heading] = ['base' => ['font-family' => 'var(--font-sans)']];
        }

        $this->save([...self::EMPTY, 'fonts' => [$font('text', 'straqe-text'), $font('sans', 'straqe-sans')], 'base' => $base]);
    }

    /**
     * @param  array<mixed>  $design
     *
     * @throws ValidationException
     */
    public function save(array $design): void
    {
        $this->settings->set([self::SETTING => $this->validate($design)]);
    }

    /** The shared CSS of every page: fonts, variables, base styles, classes. */
    public function css(): string
    {
        $classes = StyleClass::query()->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (StyleClass $class): array => ['id' => $class->id, 'name' => $class->name, 'style' => $class->style, 'css' => $class->css])
            ->all();

        return $this->compiler->compile($this->get(), array_values($classes), $this->fontMedia());
    }

    /** @return array<string, array{url: string}> font files by id */
    public function fontMedia(): array
    {
        $ids = [];

        foreach ($this->get()['fonts'] as $font) {
            foreach (is_array($font['files'] ?? null) ? $font['files'] : [] as $file) {
                if (is_array($file) && is_string($file['media'] ?? null)) {
                    $ids[] = $file['media'];
                }
            }
        }

        return Media::query()->whereKey($ids)->where('kind', MediaKind::Font)->get()
            ->mapWithKeys(fn (Media $media): array => [$media->id => ['url' => $this->storage->url($media->path)]])
            ->all();
    }

    /**
     * @param  array<mixed>  $design
     * @return array{colors: list<array<string, string>>, variables: list<array<string, string|null>>, fonts: list<array<string, mixed>>, base: array<string, array<string, array<string, string>>>, elements: array<string, array<string, array<string, string>>>, widths: array<string, string>, motion: array<string, string>, dark: array<string, int|string>}
     *
     * @throws ValidationException
     */
    public function validate(array $design): array
    {
        /** @var list<string> $problems */
        $problems = [];
        $clean = ['colors' => [], 'variables' => [], 'fonts' => [], 'base' => [], 'elements' => [], 'widths' => [], 'motion' => [], 'dark' => []];
        $colorKind = ['name' => 'color', 'group' => '', 'kind' => 'color'];
        $textKind = ['name' => 'text', 'group' => '', 'kind' => 'text'];

        foreach (['colors' => 'color', 'variables' => 'variable'] as $list => $what) {
            $keys = [];

            foreach (self::rows($design[$list] ?? null) as $row) {
                $key = is_string($row['key'] ?? null) ? trim($row['key']) : '';
                $value = is_string($row['value'] ?? null) ? trim($row['value']) : '';
                $label = mb_substr(is_string($row['label'] ?? null) ? trim($row['label']) : '', 0, 60);

                if (preg_match(DesignCompiler::KEY, $key) !== 1 || in_array($key, $keys, true)) {
                    $problems[] = (string) __('builder.design.bad_key', ['key' => mb_substr($key, 0, 40)]);
                } elseif ($list === 'colors' ? ! StyleValue::isValid($colorKind, $value) : ! DesignCompiler::isVariableValue($value)) {
                    $problems[] = (string) __("builder.design.bad_{$what}", ['key' => $key, 'value' => mb_substr($value, 0, 60)]);
                } else {
                    $group = $row['group'] ?? null;
                    // Its twin in the dark mode where it is not the one made from it (DarkColor).
                    $dark = $list === 'colors' && is_string($row['dark'] ?? null) ? trim($row['dark']) : '';

                    if ($dark !== '' && ! StyleValue::isValid($colorKind, $dark)) {
                        $problems[] = (string) __('builder.design.bad_color', ['key' => $key, 'value' => mb_substr($dark, 0, 60)]);
                        $dark = '';
                    }

                    $group = $list === 'variables' ? (in_array($group, self::GROUPS, true) ? $group : self::groupOf($key)) : null;
                    // Of a font size: "heading", "text", "none" or a name of its own; without one the name of the variable tells it.
                    $category = $group === 'size' && is_string($row['category'] ?? null)
                        ? trim(mb_substr(trim((string) preg_replace('/[\p{C}<>]+/u', '', $row['category'])), 0, 40)) : null;

                    $clean[$list][] = ['key' => $key, 'label' => $label, 'value' => $value, ...($group === null ? [] : ['group' => $group]), ...((string) $category === '' ? [] : ['category' => $category]), ...($dark === '' ? [] : ['dark' => $dark])];
                    $keys[] = $key;
                }
            }
        }

        $fontIds = Media::query()->where('kind', MediaKind::Font)->pluck('id')->all();
        $keys = [];

        foreach (self::rows($design['fonts'] ?? null) as $font) {
            $key = is_string($font['key'] ?? null) ? trim($font['key']) : '';
            $family = is_string($font['family'] ?? null) ? trim($font['family']) : '';
            $fallback = is_string($font['fallback'] ?? null) ? trim($font['fallback']) : '';
            $builtin = is_string($font['builtin'] ?? null) && isset($this->catalog->fonts()[$font['builtin']]) ? $font['builtin'] : null;

            if ($builtin !== null) {
                $family = $this->catalog->fonts()[$builtin]['family'];
            }

            if (preg_match(DesignCompiler::KEY, $key) !== 1 || in_array($key, $keys, true) || preg_match(DesignCompiler::FAMILY, $family) !== 1
                || ($fallback !== '' && ! StyleValue::isValid($textKind, $fallback))) {
                $problems[] = (string) __('builder.design.bad_font', ['key' => mb_substr($key ?: $family, 0, 40)]);

                continue;
            }

            $files = [];

            foreach (self::rows($font['files'] ?? null) as $file) {
                $weight = is_string($file['weight'] ?? null) ? $file['weight'] : '400';
                $style = ($file['style'] ?? 'normal') === 'italic' ? 'italic' : 'normal';

                if (in_array($file['media'] ?? null, $fontIds, true) && preg_match('/^[1-9]00$/', $weight) === 1) {
                    $files[] = ['media' => Value::string($file['media']), 'weight' => $weight, 'style' => $style];
                }
            }

            $clean['fonts'][] = ['key' => $key, 'label' => mb_substr(is_string($font['label'] ?? null) ? $font['label'] : '', 0, 60), 'family' => $family, 'fallback' => $fallback, 'files' => $builtin === null ? $files : [], ...($builtin === null ? [] : ['builtin' => $builtin])];
            $keys[] = $key;
        }

        $base = is_array($design['base'] ?? null) ? $design['base'] : [];

        foreach ($this->catalog->baseSelectors() as $selector) {
            if (is_array($base[$selector] ?? null)) {
                $style = $this->style($base[$selector], $selector, $problems);

                if ($style !== []) {
                    $clean['base'][$selector] = $style;
                }
            }
        }

        foreach (is_array($design['elements'] ?? null) ? $design['elements'] : [] as $type => $style) {
            $definition = is_string($type) ? $this->elements->find($type) : null;
            $isPart = is_string($type) && in_array($type, $this->catalog->styleParts(), true);

            if (($definition === null && ! $isPart) || ! is_array($style)) {
                continue;
            }

            $style = $this->style($style, $definition->label ?? (string) $type, $problems, $definition->parts ?? []);

            if ($style !== []) {
                $clean['elements'][$type] = $style;
            }
        }

        ksort($clean['elements'], SORT_STRING);
        /** @var array<string, array<string, array<string, string>>> $elements */
        $elements = $clean['elements'];
        $clean['elements'] = $elements;
        foreach (DesignCompiler::WIDTHS as $name) {
            $value = is_array($design['widths'] ?? null) && is_string($design['widths'][$name] ?? null) ? trim($design['widths'][$name]) : '';

            if ($value !== '' && ! DesignCompiler::isWidth($name, $value)) {
                $problems[] = (string) __('builder.design.bad_width', ['name' => (string) __("builder.design.widths.{$name}"), 'value' => mb_substr($value, 0, 60)]);
            } elseif ($value !== '') {
                $clean['widths'][$name] = $value;
            }
        }

        // Only choices that exist, by their names.
        $motion = is_array($design['motion'] ?? null) ? $design['motion'] : [];

        foreach (array_keys(DesignCompiler::motion($motion, $this->catalog)) as $name) {
            $clean['motion'][$name] = Value::string($motion[$name]);
        }

        // Only what differs from how a new site starts.
        $clean['dark'] = array_diff_assoc(DarkMode::settings(is_array($design['dark'] ?? null) ? $design['dark'] : []), DarkMode::settings([]));

        if ($problems !== []) {
            throw ValidationException::withMessages(['design' => array_values(array_unique($problems))]);
        }

        return $clean;
    }

    /** "space-80-40" is spacing, "heading-48-32" and "text-16-16" font sizes. */
    public static function groupOf(string $key): string
    {
        return match (true) {
            preg_match('/^(space|spacing|gap)(-|$)/', $key) === 1 => 'spacing',
            preg_match('/^(heading|text|font-size|fs)(-|$)/', $key) === 1 => 'size',
            default => 'other',
        };
    }

    /**
     * A style map (base style or global class), checked like the ones of the elements.
     *
     * @param  array<mixed>  $style
     * @param  list<string>  $problems
     * @param  list<array{key: string, selector: string}>  $parts  the pieces of an element type
     * @return array<string, array<string, string>>
     */
    public function style(array $style, string $name, array &$problems, array $parts = []): array
    {
        $properties = $this->catalog->properties();
        $clean = [];

        foreach ($this->catalog->keysOf($parts) as $key) {
            foreach (is_array($style[$key] ?? null) ? $style[$key] : [] as $property => $value) {
                $value = is_string($value) ? trim($value) : '';

                if ($value === '') {
                    continue;
                }

                if (! isset($properties[$property]) || ! StyleValue::isValid($properties[$property], $value) || str_starts_with($value, 'media:')) {
                    $problems[] = (string) __('builder.errors.bad_style', ['element' => $name, 'property' => (string) $property, 'value' => mb_substr($value, 0, 60)]);

                    continue;
                }

                $clean[$key][(string) $property] = $value;
            }
        }

        return $clean;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
