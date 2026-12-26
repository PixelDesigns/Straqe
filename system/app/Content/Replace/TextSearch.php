<?php

declare(strict_types=1);

namespace App\Content\Replace;

/**
 * What is searched and what it is replaced with (M13.2): the words as they
 * are, no pattern language, so nothing typed can surprise.
 */
final readonly class TextSearch
{
    private const int CONTEXT = 40;

    public function __construct(public string $search, public string $replace, public bool $caseSensitive) {}

    public function found(string $text): bool
    {
        return $this->search !== '' && preg_match($this->pattern(), $text) === 1;
    }

    public function replaced(string $text): string
    {
        // A callback, so "$1" or "\\" in the replacement stay what they are.
        return (string) preg_replace_callback($this->pattern(), fn (): string => $this->replace, $text);
    }

    /**
     * Where it is in the text, with some words around it.
     *
     * @return list<array{before: string, match: string, after: string}>
     */
    public function snippets(string $text, int $limit = 5): array
    {
        preg_match_all($this->pattern(), $text, $found, PREG_OFFSET_CAPTURE);
        $snippets = [];

        foreach (array_slice($found[0], 0, $limit) as [$match, $offset]) {
            $before = substr($text, 0, $offset);
            $after = substr($text, $offset + strlen($match));
            $snippets[] = [
                'before' => self::squish(mb_strlen($before) > self::CONTEXT ? '…'.mb_substr($before, -self::CONTEXT) : $before),
                'match' => $match,
                'after' => self::squish(mb_strlen($after) > self::CONTEXT ? mb_substr($after, 0, self::CONTEXT).'…' : $after),
            ];
        }

        return $snippets;
    }

    public function count(string $text): int
    {
        return $this->search === '' ? 0 : (int) preg_match_all($this->pattern(), $text);
    }

    private function pattern(): string
    {
        return '/'.preg_quote($this->search, '/').'/u'.($this->caseSensitive ? '' : 'i');
    }

    private static function squish(string $text): string
    {
        return (string) preg_replace('/\s+/u', ' ', $text);
    }
}
