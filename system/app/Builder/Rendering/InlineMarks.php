<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * Bold, italic, highlighted words and links inside a plain text setting,
 * written with signs: **bold**, _italic_, ==highlighted==, [text](address).
 * What a sign cannot close stays as it was typed. The same as
 * resources/js/builder/inlineMarks.ts (tests/fixtures/builder-marks.json).
 */
final class InlineMarks
{
    /** Its signs, in the order they are read. */
    private const array SIGNS = [
        'bold' => ['/\*\*(?=\S)(.+?)(?<=\S)\*\*/su', '<strong>', '</strong>'],
        'mark' => ['/==(?=\S)(.+?)(?<=\S)==/su', '<span class="b-mark">', '</span>'],
        'italic' => ['/(?<![\p{L}\p{N}_])_(?=\S)([^_]+?)(?<=\S)_(?![\p{L}\p{N}_])/su', '<em>', '</em>'],
    ];

    private const string LINK = '/\[([^\[\]\n]+)\]\(([^()\s]+)\)/u';

    /**
     * @param  string  $escaped  the text as Html::escape() gives it
     * @param  list<string>  $marks  which ones the setting takes
     * @param  bool  $linked  the element is a link as a whole: a link inside it is only its words
     */
    public static function html(string $escaped, array $marks, bool $linked = false): string
    {
        $text = (string) preg_replace('/\x01/', '', $escaped);
        $urls = [];

        if (in_array('link', $marks, true)) {
            // The address is put back at the end: a sign in it is not a mark.
            $text = (string) preg_replace_callback(self::LINK, function (array $match) use (&$urls, $linked): string {
                $url = Html::safeHref($match[2]);

                if ($url === null) {
                    return $match[0];
                }

                if ($linked) {
                    return $match[1];
                }

                $urls[] = $url;

                return '<a href="'."\x01".(count($urls) - 1)."\x01".'">'.$match[1].'</a>';
            }, $text);
        }

        foreach (self::SIGNS as $mark => [$pattern, $open, $close]) {
            if (in_array($mark, $marks, true)) {
                $text = (string) preg_replace_callback($pattern, fn (array $match): string => self::whole($match[1]) ? $open.$match[1].$close : $match[0], $text);
            }
        }

        return (string) preg_replace_callback('/\x01(\d+)\x01/', fn (array $match): string => $urls[(int) $match[1]] ?? '', $text);
    }

    /** The words alone: for a menu, search engines. Not escaped, before and after. */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace_callback(self::LINK, fn (array $match): string => Html::safeHref($match[2]) === null ? $match[0] : $match[1], $text);

        foreach (self::SIGNS as [$pattern]) {
            $text = (string) preg_replace($pattern, '$1', $text);
        }

        return $text;
    }

    /**
     * The first highlighted words change to others on the page (words.js);
     * with none highlighted the first word of the list goes to the end.
     *
     * @param  list<string>  $words  escaped
     */
    public static function changing(string $html, array $words, string $mode, string $pause): string
    {
        $words = array_values(array_filter(array_map(fn (string $word): string => trim(str_replace('|', '', $word)), $words), fn (string $word): bool => $word !== ''));

        if ($words === []) {
            return $html;
        }

        $start = strpos($html, '<span class="b-mark">');
        $end = $start === false ? false : strpos($html, '</span>', $start);

        if ($start === false || $end === false) {
            $first = array_shift($words);
            $html = ($html === '' ? '' : $html.' ').'<span class="b-mark">'.$first.'</span>';
            $start = (int) strrpos($html, '<span class="b-mark">');
        } else {
            $first = str_replace('|', '', strip_tags(substr($html, $start, $end - $start)));
        }

        return substr($html, 0, $start).'<span class="b-mark" data-cms-words="'.implode('|', [$first, ...$words]).'" data-mode="'.$mode.'" data-pause="'.$pause.'">'.substr($html, $start + 21);
    }

    /** Whether every tag opened in it is closed in it: marks may be in each other, but not across. */
    private static function whole(string $html): bool
    {
        preg_match_all('/<(\/?)(?:strong|span|em|a)\b/', $html, $tags);
        $depth = 0;

        foreach ($tags[1] as $slash) {
            $depth += $slash === '' ? 1 : -1;

            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0;
    }
}
