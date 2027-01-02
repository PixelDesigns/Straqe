<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Core\System\Value;
use App\Media\Library\MediaPresenter;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use Illuminate\Support\Collection;

/**
 * The last touch on a finished page, for speed (D-125). It works on the HTML
 * and the CSS themselves, so it counts for every image, whether a builder
 * element, the shop, or a text drew it:
 *
 *   - sizes for an image that came without them, and only as large as its place,
 *   - the first large image is asked for at once, the others when they come near,
 *   - a background image in three sizes,
 *   - the first image or background and the main fonts are known from the head.
 */
final readonly class PageMedia
{
    /** What fits on the first screen, about: this many letters may stand before "the first" image. */
    private const int FIRST_SCREEN = 1200;

    /** Narrower than this is an icon or a portrait, not the main image of the screen. */
    private const int LARGE = 300;

    /** Up to this window width a background is at least so wide; a phone has two or three dots a pixel. */
    private const array BACKGROUNDS = [1600 => 1600, 767 => 1000];

    public function __construct(private MediaPresenter $presenter) {}

    public function apply(RenderedPage $page): RenderedPage
    {
        $media = $this->media($page);
        $freeWidths = self::freeWidths($page->defaultsCss.$page->designCss.$page->pageCss);
        $pageCss = $this->backgrounds($page->pageCss, $media);
        $hero = self::heroPreloads($page->main, $pageCss);

        return new RenderedPage(
            header: $this->images($page->header, $media, $freeWidths, first: false, eager: true),
            main: $this->images($page->main, $media, $freeWidths, first: $hero === []),
            footer: $this->images($page->footer, $media, $freeWidths, first: false),
            defaultsCss: $page->defaultsCss,
            designCss: $this->backgrounds($page->designCss, $media),
            pageCss: $pageCss,
            schema: $page->schema,
            preloads: [...$hero, ...self::fontPreloads($page->designCss)],
            extras: $page->extras,
        );
    }

    /** @return Collection<string, Media> the images of the page by address */
    private function media(RenderedPage $page): Collection
    {
        preg_match_all('#<img\b[^>]*\ssrc="/media/([^"?]+)"#i', $page->header.$page->main.$page->footer, $images);
        preg_match_all('#url\("/media/([^"?]+)"\)#', $page->designCss.$page->pageCss, $backgrounds);
        $paths = array_values(array_unique(array_map(rawurldecode(...), [...$images[1], ...$backgrounds[1]])));

        return $paths === [] ? new Collection : Media::query()->whereIn('path', $paths)->where('kind', MediaKind::Image)->get()
            ->keyBy(fn (Media $media): string => $this->presenter->url($media))->toBase();
    }

    /**
     * @param  Collection<string, Media>  $media
     * @param  array<string, true>  $freeWidths
     */
    private function images(string $html, Collection $media, array $freeWidths, bool $first, bool $eager = false): string
    {
        if (preg_match_all('/<img\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return $html;
        }

        $result = '';
        $position = 0;
        $seen = 0;

        foreach ($matches[0] as [$tag, $offset]) {
            $before = substr($html, $position, $offset - $position);
            $result .= $before;
            $position = $offset + strlen($tag);
            $image = $media->get(html_entity_decode(self::attribute($tag, 'src') ?? ''));

            if ($image === null) {
                $result .= $tag;

                continue;
            }

            // What is shut in a menu's panel is not asked for until it opens.
            $shut = str_contains($html, '<!--/panel-->') && strrpos(substr($html, 0, $offset), '<div class="b-menu-panel">') > (strrpos(substr($html, 0, $offset), '<!--/panel-->') ?: -1);

            $main = $first && ! $shut && $seen++ === 0 && self::isOnFirstScreen($before);

            if ($main || ($eager && ! $shut)) {
                $tag = (string) preg_replace('/\sloading="lazy"/i', '', $tag);
            }

            if ($main && ($image->width ?? self::LARGE) >= self::LARGE && ! str_contains($tag, 'fetchpriority=')) {
                $tag = self::with($tag, 'fetchpriority="high"');
            }

            $result .= $this->sized($tag, $image, $freeWidths);
        }

        return $result.substr($html, $position);
    }

    /** @param array<string, true> $freeWidths */
    private function sized(string $tag, Media $image, array $freeWidths): string
    {
        if (self::attribute($tag, 'srcset') === null) {
            $srcset = $this->presenter->srcset($image);

            if ($srcset === '') {
                return $tag;
            }

            $tag = self::with($tag, 'srcset="'.e($srcset).'" sizes="100vw"');
        }

        // The place is known before the browser asks for it.
        if (self::attribute($tag, 'width') === null && self::attribute($tag, 'height') === null && $image->width !== null && $image->height !== null) {
            $tag = self::with($tag, "width=\"{$image->width}\" height=\"{$image->height}\"");
        }

        // "auto": the browser measures the place itself. It can only do so for a lazy
        // image, and an image that takes its width from the file would grow by it.
        $isFree = array_any(explode(' ', self::attribute($tag, 'class') ?? ''), fn (string $class): bool => isset($freeWidths[$class]))
            || preg_match('/(?<![\w-])width:\s*(auto|fit-content|min-content|max-content)/', self::attribute($tag, 'style') ?? '') === 1;

        return self::attribute($tag, 'loading') === 'lazy' && ! $isFree
            ? (string) preg_replace('/\ssizes="(?!auto)/i', ' sizes="auto, ', $tag, 1)
            : $tag;
    }

    /** @return array<string, true> classes that let an element take the width of its content */
    private static function freeWidths(string $css): array
    {
        preg_match_all('/([^{}]+)\{[^{}]*(?<![\w-])width:\s*(?:auto|fit-content|min-content|max-content)/', $css, $rules);
        preg_match_all('/\.([\w-]+)/', implode(' ', $rules[1]), $classes);

        return array_fill_keys($classes[1], true);
    }

    /**
     * The address becomes a variable with one value per window width, so the
     * rules that use it (hover, breakpoints) stay as they are.
     *
     * @param  Collection<string, Media>  $media
     */
    private function backgrounds(string $css, Collection $media): string
    {
        /** @var array<int, array<string, string>> $values by window width, 0 is any */
        $values = [0 => []] + array_fill_keys(array_keys(self::BACKGROUNDS), []);

        $css = (string) preg_replace_callback('#url\("(/media/[^"]+)"\)#', function (array $match) use ($media, &$values): string {
            $image = $media->get($match[1]);
            $widths = $image === null ? [] : $this->presenter->widths($image);

            if ($widths === []) {
                return $match[0];
            }

            $name = '--bg-'.substr(sha1($match[1]), 0, 8);
            $values[0][$name] = $match[0];

            foreach (self::BACKGROUNDS as $window => $width) {
                $url = array_find($widths, fn (string $url, int $candidate): bool => $candidate >= $width);

                if ($url !== null && $url !== $match[1]) {
                    $values[$window][$name] = "url(\"{$url}\")";
                }
            }

            return "var({$name})";
        }, $css);

        $rules = '';

        foreach ($values as $window => $variables) {
            if ($variables !== []) {
                $rule = ':root{'.implode(';', array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($variables), $variables)).'}';
                $rules .= ($window === 0 ? $rule : "@media (max-width:{$window}px){{$rule}}")."\n";
            }
        }

        return $rules.$css;
    }

    /**
     * A background on the first screen: the browser would only learn of it
     * after the whole page and its CSS.
     *
     * @return list<array<string, string>>
     */
    private static function heroPreloads(string $main, string $pageCss): array
    {
        preg_match_all('/<img\b|\be-([0-9a-z]+)/', $main, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as $index => [$found, $offset]) {
            if ($found === '<img' || ! self::isOnFirstScreen(substr($main, 0, $offset))) {
                return [];
            }

            $id = $matches[1][$index][0];

            if (preg_match('/^\.e-'.$id.'\{[^}]*background-image:var\((--bg-[0-9a-f]{8})\)/m', $pageCss, $rule) !== 1) {
                continue;
            }

            preg_match_all('/(?:@media \(max-width:(\d+)px\)\{)?:root\{[^}]*'.$rule[1].':url\("([^"]+)"\)/', $pageCss, $values, PREG_SET_ORDER);
            $links = [];
            $below = 0;

            // From the narrowest window up: each up to where the next begins.
            foreach (array_reverse($values) as $value) {
                $limits = array_filter([$below > 0 ? '(min-width:'.($below + 0.02).'px)' : null, $value[1] === '' ? null : "(max-width:{$value[1]}px)"]);
                $links[] = ['as' => 'image', 'href' => $value[2], 'fetchpriority' => 'high', ...($limits === [] ? [] : ['media' => implode(' and ', $limits)])];
                $below = (int) $value[1];
            }

            return $links;
        }

        return [];
    }

    /**
     * The font file of the text and that of the main heading.
     *
     * @return list<array<string, string>>
     */
    private static function fontPreloads(string $css): array
    {
        // A font cut into parts by script (the system's own) is preloaded by its Latin part: the others load when the text needs them.
        preg_match_all('/@font-face\{font-family:"([^"]+)";src:url\("([^"]+)"\) format\("woff2"\);font-weight:(\d+)(?: (\d+))?;font-style:normal;font-display:swap(?:;unicode-range:(U\+0000-00FF[^}]*)|(?=\}))/', $css, $faces, PREG_SET_ORDER);

        if ($faces === []) {
            return [];
        }

        $body = self::font($css, 'body', null);
        $heading = self::font($css, 'h1', $body['family'] ?? null) ?? ['family' => $body['family'] ?? null, 'weight' => 700];
        $links = [];

        foreach ([[$body['family'] ?? null, $body['weight'] ?? 400], [$heading['family'], $heading['weight'] ?? 700]] as [$family, $weight]) {
            $files = array_filter($faces, fn (array $face): bool => $face[1] === $family);
            // A variable font has every weight between its two ends.
            $distance = fn (array $face): int => ($face[4] ?? '') !== '' && $weight >= Value::int($face[3]) && $weight <= Value::int($face[4]) ? 0 : abs(Value::int($face[3]) - $weight);
            usort($files, fn (array $a, array $b): int => $distance($a) <=> $distance($b));

            if ($files !== []) {
                $links[$files[0][2]] = ['as' => 'font', 'type' => 'font/woff2', 'href' => $files[0][2], 'crossorigin' => 'anonymous'];
            }
        }

        return array_values($links);
    }

    /** @return array{family: string|null, weight: int|null}|null what the design says of an element's font */
    private static function font(string $css, string $element, ?string $inherited): ?array
    {
        if (preg_match('/^'.$element.'\{([^}]*)\}/m', $css, $rule) !== 1) {
            return null;
        }

        preg_match('/(?<![\w-])font-weight:(\d+)/', $rule[1], $weight);
        $family = preg_match('/(?<![\w-])font-family:([^;]+)/', $rule[1], $found) === 1 ? $found[1] : null;

        // "var(--font-sans)": its value is in the same CSS.
        if ($family !== null && preg_match('/^var\((--[\w-]+)/', $family, $name) === 1) {
            $family = preg_match('/[{;]'.preg_quote($name[1], '/').':([^;}]+)/', $css, $value) === 1 ? $value[1] : null;
        }

        return [
            'family' => $family === null ? $inherited : trim(explode(',', $family)[0], " \"'"),
            'weight' => isset($weight[1]) ? (int) $weight[1] : null,
        ];
    }

    private static function isOnFirstScreen(string $before): bool
    {
        return mb_strlen(trim((string) preg_replace('/\s+/', ' ', strip_tags($before)))) <= self::FIRST_SCREEN;
    }

    private static function attribute(string $tag, string $name): ?string
    {
        return preg_match('/\s'.$name.'="([^"]*)"/i', $tag, $match) === 1 ? $match[1] : null;
    }

    private static function with(string $tag, string $attributes): string
    {
        return (string) preg_replace_callback('/^<img\b/i', fn (array $match): string => "{$match[0]} {$attributes}", $tag, 1);
    }
}
