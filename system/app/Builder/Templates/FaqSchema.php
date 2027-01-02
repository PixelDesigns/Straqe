<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Rendering\InlineMarks;
use App\Core\System\Value;

/**
 * The FAQPage of schema.org from the accordions marked "GYIK" (M12.1): each
 * item's title is a question, the text inside it the answer. Google shows
 * these as questions under the page in its results.
 */
final class FaqSchema
{
    /**
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>> nothing when no accordion is marked
     */
    public static function from(array $tree): array
    {
        $questions = [];

        self::walk($tree, function (array $node) use (&$questions): void {
            if (($node['type'] ?? null) !== 'accordion' || (Value::array($node['settings'] ?? null)['faq'] ?? false) !== true) {
                return;
            }

            foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $item) {
                if (! is_array($item) || ($item['type'] ?? null) !== 'accordion-item') {
                    continue;
                }

                $question = trim(Value::string(Value::array($item['settings'] ?? null)['summary'] ?? null));
                $answer = trim((string) preg_replace('/\s+/u', ' ', self::text(is_array($item['children'] ?? null) ? array_values($item['children']) : [])));

                if ($question !== '' && $answer !== '') {
                    $questions[] = ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
                }
            }
        });

        return $questions === [] ? [] : [['@type' => 'FAQPage', 'mainEntity' => $questions]];
    }

    /** @param list<mixed> $nodes */
    private static function text(array $nodes): string
    {
        $text = '';

        self::walk($nodes, function (array $node) use (&$text): void {
            $settings = Value::array($node['settings'] ?? null);

            foreach (['text', 'html'] as $key) {
                $value = $settings[$key] ?? null;

                if (is_string($value)) {
                    $value = $key === 'text' ? InlineMarks::plain($value) : $value;
                    $text .= ' '.html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>'], ' ', $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }

            foreach (Value::array($settings['items'] ?? null) as $item) {
                $text .= is_string($item) ? ' '.$item : '';
            }
        });

        return $text;
    }

    /**
     * @param  list<mixed>  $nodes
     * @param  callable(array<string, mixed>): void  $each
     */
    private static function walk(array $nodes, callable $each): void
    {
        foreach ($nodes as $node) {
            if (is_array($node)) {
                /** @var array<string, mixed> $node */
                $each($node);
                self::walk(is_array($node['children'] ?? null) ? array_values($node['children']) : [], $each);
            }
        }
    }
}
