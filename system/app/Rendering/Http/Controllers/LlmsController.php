<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Placeholders;
use App\Core\Settings\Settings;
use App\Rendering\Pages\IndexableEntries;
use App\Rendering\Pages\SeoHead;
use Illuminate\Http\Response;

/**
 * /llms.txt (llmstxt.org): the site for language models in Markdown, its
 * name, description and pages by type with a line each. Only when switched
 * on in Settings → SEO, never while the site is hidden.
 */
final readonly class LlmsController
{
    private const int PER_TYPE = 200;

    public function __invoke(Settings $settings, IndexableEntries $indexable, SeoHead $seo): Response
    {
        abort_if($settings->get('seo.llms_txt') !== true || $seo->hidden(), 404);

        $text = '# '.self::line($settings->string('site.name'))."\n";
        $description = self::line($settings->string('seo.description'));
        $text .= $description === '' ? '' : "\n> {$description}\n";

        foreach ($indexable->types() as $type) {
            $lines = [];
            $indexable->each(function (Entry $entry, string $path) use (&$lines, $seo): void {
                // Its own settings keep it from the assistants.
                if (($entry->seo['nollms'] ?? false) === true || ($entry->seo['noai'] ?? false) === true) {
                    return;
                }

                $about = self::line((string) ($entry->seo['ai_summary'] ?? '') ?: (string) ($entry->seo['description'] ?? '') ?: self::excerpt((string) $entry->search_text));
                $lines[] = '- ['.self::line($entry->title).']('.$seo->absolute($path).')'.($about === '' ? '' : ": {$about}");
            }, $type->key, self::PER_TYPE, withText: true);

            if ($lines !== []) {
                $text .= "\n## ".self::line($type->plural)."\n\n".implode("\n", $lines)."\n";
            }
        }

        return response(app(Placeholders::class)->text($text))
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /** One line of Markdown: no line breaks, no brackets that would break a link. */
    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], ['(', ')'], $text)));
    }

    private static function excerpt(string $text): string
    {
        $text = self::line($text);

        if (mb_strlen($text) <= 140) {
            return $text;
        }

        $cut = mb_substr($text, 0, 139);
        $space = mb_strrpos($cut, ' ');

        return rtrim(mb_substr($cut, 0, $space === false ? 139 : $space), ' ,.;:–-').'…';
    }
}
