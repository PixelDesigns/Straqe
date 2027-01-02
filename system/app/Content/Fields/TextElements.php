<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Core\Models\User;
use Closure;

/**
 * Elements of the builder inside a written text (D-175): a podcast, a chart,
 * a form between two paragraphs. The text holds each as
 *   <figure data-element="{…}"></figure>
 * with its settings as JSON, so it goes wherever the text goes (revisions,
 * translations, copies). It is never trusted: the source checks it when it is
 * saved, and again when it is drawn. Without a source (the builder is off)
 * the elements stay in the text and are not shown.
 */
final class TextElements
{
    private const string FIGURE = '/<figure\b[^>]*?\sdata-element="([^"]*)"[^>]*>.*?<\/figure>/s';

    private ?TextElementSource $source = null;

    public function use(TextElementSource $source): void
    {
        $this->source = $source;
    }

    public function isServed(): bool
    {
        return $this->source !== null;
    }

    public function allows(User $user): bool
    {
        return $this->source?->allows($user) ?? false;
    }

    public static function has(string $html): bool
    {
        return str_contains($html, 'data-element="');
    }

    /**
     * Puts something in the place of every element.
     *
     * @param  Closure(array<mixed>, string): string  $place  the element, and its JSON as written
     */
    public static function map(string $html, Closure $place): string
    {
        return ! self::has($html) ? $html : (string) preg_replace_callback(self::FIGURE, function (array $match) use ($place): string {
            $json = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $node = json_decode($json, true, 32);

            return is_array($node) ? $place($node, $json) : '';
        }, $html);
    }

    /** The text alone: for a card, a feed, the API, or where no one can draw them. */
    public static function without(string $html): string
    {
        return self::map($html, fn (): string => '');
    }

    /** @return list<array<mixed>> */
    public static function find(string $html): array
    {
        $found = [];
        self::map($html, function (array $node) use (&$found): string {
            $found[] = $node;

            return '';
        });

        return $found;
    }

    /** The text as it is stored: every element checked, each with an id of its own. */
    public function clean(string $html): string
    {
        $ids = [];

        return self::map($html, function (array $node) use (&$ids): string {
            // A copy beside the original gets ids of its own, with everything in it.
            $own = self::ids($node);

            if (in_array('', $own, true) || count(array_unique([...$ids, ...$own])) < count($ids) + count($own)) {
                $node = self::renamed($node, md5(count($ids).'|'.json_encode($node)));
                $own = self::ids($node);
            }

            array_push($ids, ...$own);
            $clean = $this->source === null ? $node : $this->source->clean($node);

            return $clean === null ? '' : self::figure($clean);
        });
    }

    /** @return list<string> what the editor should hear about */
    public function problems(string $html): array
    {
        $source = $this->source;

        return $source === null ? [] : array_values(array_unique(array_filter(array_map($source->problem(...), self::find($html)))));
    }

    /** @return list<string> */
    public function mediaIds(string $html): array
    {
        $source = $this->source;

        return $source === null ? [] : array_merge([], ...array_map($source->mediaIds(...), self::find($html)));
    }

    /** The words of the elements, for the search. */
    public function words(string $html): string
    {
        $words = [];
        $source = $this->source;

        if ($source === null) {
            return '';
        }

        foreach (self::find($html) as $node) {
            $source->texts($node, function (string $text, bool $isHtml) use (&$words): string {
                $words[] = $isHtml ? HtmlCleaner::toText($text) : $text;

                return $text;
            });
        }

        return trim(implode(' ', $words));
    }

    /**
     * Search and replace: the text around the elements at once, then the
     * texts of each element, never the JSON itself.
     *
     * @param  Closure(string, bool): string  $visit
     */
    public function replace(string $html, Closure $visit): string
    {
        if (! self::has($html)) {
            return $visit($html, true);
        }

        $nodes = [];
        // A paragraph no one can type holds the place meanwhile.
        $around = $visit(self::map($html, function (array $node) use (&$nodes): string {
            $nodes[] = $this->source === null ? null : $node;

            return '<p>'."\u{E000}".(count($nodes) - 1)."\u{E000}".'</p>';
        }), true);
        $originals = self::find($html);

        return (string) preg_replace_callback("/<p>\u{E000}(\\d+)\u{E000}<\\/p>/u", fn (array $match): string => self::figure(
            $this->source === null ? $originals[(int) $match[1]] : $this->source->texts($originals[(int) $match[1]], $visit),
        ), $around);
    }

    /**
     * @param  array<mixed>  $node
     * @return list<string> an empty one where the id is no good
     */
    private static function ids(array $node): array
    {
        $id = $node['id'] ?? null;
        $ids = [is_string($id) && preg_match('/^[a-z0-9]{4,12}$/', $id) === 1 ? $id : ''];

        foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
            array_push($ids, ...(is_array($child) ? self::ids($child) : []));
        }

        return $ids;
    }

    /**
     * @param  array<mixed>  $node
     * @return array<mixed>
     */
    private static function renamed(array $node, string $seed): array
    {
        $node['id'] = 't'.substr($seed, 0, 9);

        if (is_array($node['children'] ?? null)) {
            $children = $node['children'];

            foreach ($children as $index => $child) {
                $children[$index] = is_array($child) ? self::renamed($child, md5($seed.$index)) : $child;
            }

            $node['children'] = $children;
        }

        return $node;
    }

    /** @param array<mixed> $node */
    private static function figure(array $node): string
    {
        return '<figure data-element="'.htmlspecialchars((string) json_encode($node, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES).'"></figure>';
    }
}
