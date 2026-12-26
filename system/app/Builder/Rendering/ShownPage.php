<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Content\Models\Entry;
use App\Core\Settings\Settings;

/**
 * What the elements know of the page they are drawn on: which entry it is
 * and what stands above it (the logo of a page), how long it is (the
 * reading time), and the name of the site. The same as ShownPage in
 * builder/types.ts.
 */
final readonly class ShownPage
{
    private const int MAX_DEPTH = 10;

    /**
     * @param  list<string>  $ids  the entry and its translations: a page picked in one language means it in all
     * @param  list<list<string>>  $above  the pages above it the same way, the nearest first
     * @param  string  $type  the content type, or the list shown ("taxonomy:category")
     * @param  int  $words  of the content, 0 where there is nothing to read (a list)
     */
    public function __construct(
        public array $ids = [],
        public array $above = [],
        public string $type = '',
        public int $words = 0,
        public string $site = '',
    ) {}

    public static function of(?Entry $entry, string $type, int $words = 0): self
    {
        $above = [];
        $parent = $entry?->parent;

        while ($parent instanceof Entry && count($above) < self::MAX_DEPTH) {
            $above[] = self::versions($parent);
            $parent = $parent->parent;
        }

        return new self($entry === null ? [] : self::versions($entry), $above, $type, $words, app(Settings::class)->string('site.name'));
    }

    public function withWords(int $words): self
    {
        return new self($this->ids, $this->above, $this->type, $words, $this->site);
    }

    /** The words a visitor reads: the text of the HTML without its scripts, styles and pictures. */
    public static function words(string $html): int
    {
        $text = html_entity_decode(strip_tags((string) preg_replace(['/<(script|style|svg|noscript)\b.*?<\/\1>/is', '/</'], [' ', ' <'], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’.,-][\p{L}\p{N}]+)*/u', $text);
    }

    /** @return array{ids: list<string>, above: list<list<string>>, type: string, words: int, site: string} */
    public function toArray(): array
    {
        return ['ids' => $this->ids, 'above' => $this->above, 'type' => $this->type, 'words' => $this->words, 'site' => $this->site];
    }

    /** @return list<string> */
    private static function versions(Entry $entry): array
    {
        /** @var list<string> $ids */
        $ids = Entry::query()->where('translation_group', $entry->translation_group)->orderBy('id')->pluck('id')->all();

        return $ids;
    }
}
