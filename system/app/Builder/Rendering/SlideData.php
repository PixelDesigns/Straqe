<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Builder\Blocks\BuilderMedia;
use App\Builder\Elements\ElementDefinition;
use App\Builder\Templates\DynamicData;
use App\Core\Language\LocalizedText;

/**
 * Where the slides of the content slides element come from when nobody typed
 * them (D-143): the entries of a query, the rows of a repeater field or the
 * pictures of a folder. Each becomes the settings of one slide, bound to its
 * data, so a slide is drawn by the same template whatever it is made of. The
 * same steps are in resources/js/builder/slideData.ts.
 */
final class SlideData
{
    /** What of the data can fill in which part of a slide. */
    public const array SLOTS = [
        'image' => ['media', 'gallery'],
        'kicker' => ['text'],
        'heading' => ['text'],
        'text' => ['text', 'html'],
        'link' => ['url'],
    ];

    /** A part nothing should fill in. */
    public const string NONE = 'none';

    /**
     * The data of every slide, or null when the slides are typed by hand.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array<string, array{kind: string, value: string}>>|null
     */
    public static function rows(string $id, array $settings, RenderContext $context): ?array
    {
        switch ($settings['source'] ?? null) {
            case 'query':
                return $context->queries[$id]['items'] ?? [];

            case 'rows':
                $bound = $settings['rows'] ?? null;
                $data = is_array($bound) && is_string($bound['dynamic'] ?? null) ? ($context->data[$bound['dynamic']] ?? null) : null;

                return $data !== null && $data['kind'] === 'rows' ? DynamicData::rows($data['value']) : [];

            case 'folder':
                $rows = [];

                foreach ($context->sets[BuilderMedia::setKey($settings) ?? ''] ?? [] as $file) {
                    // Called by its description in the media library.
                    $rows[] = ['title' => ['kind' => 'text', 'value' => $context->media[$file]['alt'] ?? ''], 'image' => ['kind' => 'media', 'value' => $file]];
                }

                return $rows;
        }

        return null;
    }

    /**
     * The settings of one slide, each part bound to the data the element
     * names for it, or to what fits by itself.
     *
     * @param  array<string, mixed>  $settings  of the content slides element
     * @param  array<string, array{kind: string, value: string}>  $data
     * @return array<string, mixed>
     */
    public static function settings(ElementDefinition $definition, array $settings, array $data, string $locale): array
    {
        $slide = [];

        foreach (array_keys(self::SLOTS) as $slot) {
            $key = self::part($slot, $settings, $data);

            if ($key !== null) {
                $slide[$slot] = ['dynamic' => $key];
            }
        }

        if (($settings['show_more'] ?? true) !== false) {
            $more = $settings['more'] ?? null;
            $default = $definition->setting('more')['default'] ?? null;
            $slide['button'] = is_string($more) && $more !== '' ? $more : (is_array($default) ? (string) LocalizedText::of($default, $locale) : '');
        }

        return $slide;
    }

    /**
     * The key of the data that fills in a part: the one chosen, or what fits by itself.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, array{kind: string, value: string}>  $data
     */
    private static function part(string $slot, array $settings, array $data): ?string
    {
        $chosen = $settings["{$slot}_from"] ?? null;
        $key = is_string($chosen) && $chosen !== '' ? $chosen : self::fitting($slot, $data);

        return $key === self::NONE ? null : $key;
    }

    /**
     * The picture of an entry a query found, for the image and the gallery.
     *
     * @param  array<string, mixed>  $settings  of the element: "image_from"
     * @param  array<string, array{kind: string, value: string}>  $data
     * @return array{id: string, title: string, url: string}|null null when it has none
     */
    public static function picture(array $settings, array $data): ?array
    {
        $found = $data[self::part('image', $settings, $data) ?? ''] ?? null;
        $id = $found !== null && in_array($found['kind'], self::SLOTS['image'], true) ? explode(',', $found['value'])[0] : '';

        return $id === '' ? null : ['id' => $id, 'title' => $data['title']['value'] ?? '', 'url' => $data['url']['value'] ?? ''];
    }

    /**
     * What fills in a part when nothing was chosen for it: the title, the
     * excerpt and the address of an entry, its first picture; of a row the
     * first field of the right kind.
     *
     * @param  array<string, array{kind: string, value: string}>  $data
     */
    private static function fitting(string $slot, array $data): ?string
    {
        $isRow = ! isset($data['title']);

        if ($slot === 'heading' && ! $isRow) {
            return 'title';
        }

        if ($slot === 'text' && ! $isRow) {
            return isset($data['excerpt']) ? 'excerpt' : null;
        }

        if ($slot === 'link' && isset($data['url'])) {
            return 'url';
        }

        // The category above the title only when it is asked for.
        if ($slot === 'kicker') {
            return null;
        }

        $heading = $slot === 'text' ? self::fitting('heading', $data) : null;

        foreach ($data as $key => $value) {
            if (in_array($value['kind'], self::SLOTS[$slot], true) && $key !== $heading && ($slot !== 'image' || $value['value'] !== '')) {
                return $key;
            }
        }

        return null;
    }

    /** Its own id, one the renderer takes; not the element's, whose styles are not the slide's. */
    public static function id(string $parent, int $index): string
    {
        return substr($parent, 0, 8).'x'.$index;
    }
}
