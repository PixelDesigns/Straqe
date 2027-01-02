<?php

declare(strict_types=1);

namespace App\Content\Views;

use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * What a module puts on every page of the site without a place of its own
 * in it: something at the end of the body, and words for those who open the
 * source. It is stored with the page, so it must be the same for everybody.
 */
#[Singleton]
final class PageAdditions
{
    /** @var list<Closure(string, bool): string> */
    private array $atEnd = [];

    /** @var list<Closure(): string> */
    private array $comments = [];

    /** @var list<Closure(): list<string>> */
    private array $waits = [];

    /** @param Closure(string, bool): string $html gets the parts of the page, and whether it may be measured (not a preview, nor a page with a secret address); gives markup */
    public function atEnd(Closure $html): void
    {
        $this->atEnd[] = $html;
    }

    /** @param Closure(): string $text plain text; it can not get out of the comment */
    public function comment(Closure $text): void
    {
        $this->comments[] = $text;
    }

    public function end(string $page, bool $isMeasured = true): string
    {
        return implode('', array_map(fn (Closure $html): string => $html($page, $isMeasured), $this->atEnd));
    }

    /** @param Closure(): list<string> $categories the consents what it adds waits for ("statistics", "marketing"): the cookie banner asks for them */
    public function waitsFor(Closure $categories): void
    {
        $this->waits[] = $categories;
    }

    /** @return list<string> */
    public function waits(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (Closure $categories): array => $categories(), $this->waits))));
    }

    /** The words as a comment right after the doctype, where a source view begins. */
    public function signed(string $html): string
    {
        $comment = implode('', array_map(function (Closure $text): string {
            $safe = self::inert($text());

            return $safe === '' ? '' : "<!--\n{$safe}\n-->\n";
        }, $this->comments));

        return $comment === '' ? $html : (string) preg_replace_callback('/\A<!DOCTYPE html>\s*/i', fn (array $match): string => "<!DOCTYPE html>\n{$comment}", $html, 1);
    }

    /** Drawings made of signs stay as they are, only what would end a comment is broken up. */
    private static function inert(string $text): string
    {
        $text = (string) preg_replace('/[^\P{C}\n]/u', '', str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text));

        return rtrim(trim((string) preg_replace('/--(!?)>/', '--$1 >', str_replace('<!--', '< !--', $text)), "\n"));
    }
}
