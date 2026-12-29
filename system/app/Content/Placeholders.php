<?php

declare(strict_types=1);

namespace App\Content;

use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * Something kept in one place and named in the texts ("{price.website}"):
 * a module says what stands for it, and it is put in when a page is
 * finished, wherever it was written: a field, an element, a description.
 *
 * With its module switched off, or once it is gone, nothing is shown: the
 * sign itself is never for a visitor.
 */
#[Singleton]
final class Placeholders
{
    /** The kinds the modules may bring; known here, so that they disappear with a module switched off. */
    private const string SIGN = '/\{(price)\.([a-z][a-z0-9_]{0,39})\}/';

    /** @var array<string, Closure(string, string): ?string> */
    private array $sources = [];

    public function __construct(private readonly Locales $locales) {}

    /** @param Closure(string, string): ?string $value by its key and the language; a plain text */
    public function add(string $kind, Closure $value): void
    {
        $this->sources[$kind] = $value;
    }

    public function text(string $text): string
    {
        return $this->fill($text, fn (string $value): string => $value);
    }

    /** Also right between quotes, and in the data for search engines (a module gives no backslash). */
    public function html(string $html): string
    {
        return $this->fill($html, fn (string $value): string => e($value));
    }

    /**
     * Every text of an answer of the API; what is under "html" is markup.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function data(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = match (true) {
                is_array($value) => $this->data($value),
                is_string($value) => str_contains($value, '<') ? $this->html($value) : $this->text($value),
                default => $value,
            };
        }

        return $data;
    }

    /** @param Closure(string): string $write */
    private function fill(string $text, Closure $write): string
    {
        return str_contains($text, '{price.') ? (string) preg_replace_callback(
            self::SIGN,
            fn (array $match): string => $write((string) (isset($this->sources[$match[1]]) ? $this->sources[$match[1]]($match[2], $this->locales->current()) : '')),
            $text,
        ) : $text;
    }
}
