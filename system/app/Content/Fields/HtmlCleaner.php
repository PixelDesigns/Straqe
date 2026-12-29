<?php

declare(strict_types=1);

namespace App\Content\Fields;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Lets only those elements through that the editor can make (spec 10). */
final class HtmlCleaner
{
    private ?HtmlSanitizer $sanitizer = null;

    /** @param bool $withElements whether elements of the builder may stand in it (TextElements); who allows them checks them */
    public function clean(string $html, bool $withElements = false): string
    {
        $clean = $this->sanitizer()->sanitize($html);
        // The four kinds the editor knows; anything else is a plain note.
        $clean = (string) preg_replace('/<aside(?! data-callout="(?:info|tip|warning|success)")[^>]*>/', '<aside data-callout="info" role="note">', $clean);

        // Only the place of the table of contents is kept, never what is in it (TableOfContents).
        $clean = (string) preg_replace('#<nav\b[^>]*>.*?</nav>#s', '<nav data-toc="1"></nav>', $clean);

        if (! $withElements) {
            $clean = TextElements::without($clean);
        }

        // An image that is not from the library (pasted from elsewhere) goes.
        return trim((string) preg_replace('/<img\b(?![^>]*\sdata-media-id="[0-9a-hjkmnp-tv-z]{26}")[^>]*>/i', '', $clean));
    }

    public static function toText(string $html, bool $keepLines = false): string
    {
        // Without this the last word of a paragraph sticks to the next one.
        $spaced = (string) preg_replace('#<(br|hr)\b[^>]*>|</(p|h[1-6]|li|blockquote|pre|td|th|table|aside)>#i', "$0\n", $html);
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace($keepLines ? '/[^\S\n]+/u' : '/\s+/u', ' ', $text);

        return trim($keepLines ? (string) preg_replace('/\s*\n\s*/u', "\n", $text) : $text);
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer === null) {
            $config = new HtmlSanitizerConfig;

            foreach (['p', 'br', 'strong', 'em', 'u', 's', 'h2', 'h3', 'h4', 'ul', 'li', 'blockquote', 'pre', 'code', 'hr'] as $element) {
                $config = $config->allowElement($element);
            }

            // "Blocked" elements go, but what is inside them stays.
            $this->sanitizer = new HtmlSanitizer(
                $config
                    ->allowElement('ol', ['start'])
                    ->allowElement('a', ['href', 'target', 'title'])
                    // Only files of our own library, never from other sites.
                    ->allowElement('img', ['src', 'alt', 'title', 'width', 'height', 'data-media-id'])
                    ->allowMediaSchemes([])
                    ->allowRelativeMedias()
                    // Tables and callouts (resources/js/lib/richtextBlocks.ts).
                    ->allowElement('figure', ['data-table', 'data-element'])
                    ->allowElement('table')
                    ->allowElement('thead')
                    ->allowElement('tbody')
                    ->allowElement('tr')
                    ->allowElement('th', ['colspan', 'rowspan'])
                    ->allowElement('td', ['colspan', 'rowspan'])
                    ->allowElement('nav', ['data-toc'])
                    ->allowElement('aside', ['data-callout'])
                    ->forceAttribute('aside', 'role', 'note')
                    ->blockElement('h1')
                    ->blockElement('div')
                    ->blockElement('span')
                    ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
                    ->allowRelativeLinks()
                    // A new tab must not get control over ours.
                    ->forceAttribute('a', 'rel', 'noopener')
                    ->withMaxInputLength(-1),
            );
        }

        return $this->sanitizer;
    }
}
