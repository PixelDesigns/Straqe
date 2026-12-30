<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Schema\ContentType;
use App\Core\Settings\Settings;
use Illuminate\Support\Str;

/**
 * The table of contents of a written text (D-174): where the editor put it
 * by hand, or by itself in the content types picked on Settings → Content.
 * It is drawn on the server, so its links are there without a script.
 */
final readonly class TableOfContents
{
    /** What the editor writes in the text (resources/js/lib/richtextBlocks.ts). */
    public const string MARK = '<nav data-toc="1"></nav>';

    /** @var list<string> */
    public const array PLACES = ['start', 'heading', 'paragraph'];

    private const string HEADING = '/<(h[23])>(.*?)<\/\1>/s';

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define('content.toc_types', []);
        $settings->define('content.toc_at', 'heading');
        // After which paragraph, and how many headings are worth a list.
        $settings->define('content.toc_after', 1);
        $settings->define('content.toc_min', 3);
        $settings->define('content.toc_deep', true);
    }

    /** @return list<string> the content types whose texts get one by themselves */
    public static function types(Settings $settings): array
    {
        $types = $settings->get('content.toc_types');

        return is_array($types) ? array_values(array_filter($types, is_string(...))) : [];
    }

    /** Lists the headings of the text; without a place for it the text is as it was. */
    public function draw(string $html, ContentType $type, bool $main): string
    {
        $byHand = str_contains($html, self::MARK);

        if (! $byHand && ! ($main && in_array($type->key, self::types($this->settings), true))) {
            return $html;
        }

        $deep = $this->settings->get('content.toc_deep') === true;
        $found = preg_match_all($deep ? self::HEADING : '/<(h2)>(.*?)<\/\1>/s', $html);

        if ($found < ($byHand ? 1 : max(1, $this->settings->integer('content.toc_min')))) {
            return self::without($html);
        }

        if (! $byHand) {
            $html = $this->place($html);
        }

        $used = [];
        $items = [];
        $html = (string) preg_replace_callback(self::HEADING, function (array $match) use (&$used, &$items, $deep): string {
            $text = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text === '') {
                return $match[0];
            }

            $base = Str::slug($text) ?: 'resz';

            for ($id = $base, $number = 2; isset($used[$id]); $number++) {
                $id = "{$base}-{$number}";
            }

            $used[$id] = true;

            if ($match[1] === 'h2' || $deep) {
                $items[] = [$match[1], '<a href="#'.$id.'">'.e($text).'</a>'];
            }

            return "<{$match[1]} id=\"{$id}\">{$match[2]}</{$match[1]}>";
        }, $html);

        // One is enough, where it stands first.
        $at = (int) strpos($html, self::MARK);

        return substr($html, 0, $at).self::markup($items).self::without(substr($html, $at));
    }

    /** The text without the place of the list: for a feed, a card, the API. */
    public static function without(string $html): string
    {
        return str_replace(self::MARK, '', $html);
    }

    private function place(string $html): string
    {
        $at = match ($this->settings->string('content.toc_at')) {
            'start' => 0,
            'paragraph' => self::afterParagraph($html, max(1, $this->settings->integer('content.toc_after'))),
            // A text with smaller headings only gets it before the first of those.
            default => (int) (strpos($html, '<h2>') ?: strpos($html, '<h3>')),
        };

        return substr($html, 0, $at).self::MARK.substr($html, $at);
    }

    /** After the paragraph with this number, not counting the ones in a list, a quote, a table or a note. */
    private static function afterParagraph(string $html, int $number): int
    {
        preg_match_all('#<(/?)(p|ul|ol|blockquote|figure|aside|table)\b[^>]*>#', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $depth = 0;
        $at = 0;

        foreach ($tags as $tag) {
            $closes = $tag[1][0] === '/';

            if ($tag[2][0] !== 'p') {
                $depth += $closes ? -1 : 1;
            } elseif ($closes && $depth === 0) {
                $at = $tag[0][1] + strlen($tag[0][0]);

                if (--$number === 0) {
                    break;
                }
            }
        }

        return $at;
    }

    /** @param list<array{0: string, 1: string}> $items */
    private static function markup(array $items): string
    {
        $list = '';
        $open = false;
        $under = false;

        foreach ($items as [$level, $link]) {
            // An h3 under the h2 before it; one with none before stands on its own.
            if ($level === 'h3' && $under) {
                $list = $open ? $list : substr($list, 0, -5).'<ol>';
                $open = true;
                $list .= "<li>{$link}</li>";

                continue;
            }

            $list .= ($open ? '</ol></li>' : '')."<li>{$link}</li>";
            $open = false;
            $under = $under || $level === 'h2';
        }

        return '<nav class="b-toc cms-toc" aria-label="'.e(__('public.toc_label')).'"><p class="b-toc-title">'.e(__('public.toc_title')).'</p><ol class="b-toc-list">'.$list.($open ? '</ol></li>' : '').'</ol></nav>';
    }
}
