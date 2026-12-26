<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * The display conditions of an element (M12.3): every one must hold, or the
 * element is not drawn at all. The same rules as builder/conditions.ts.
 *
 *  - language: only in these languages,
 *  - date: from (inclusive) and/or until (exclusive), site time "YYYY-MM-DDTHH:MM",
 *  - field: a value of the entry (a template's data) is filled or empty.
 *
 * On the builder's canvas every element shows, so it can be edited.
 */
final class Conditions
{
    public const array KINDS = ['language', 'date', 'field'];

    private const string DATE = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/';

    /**
     * Keeps only well-formed conditions.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(mixed $conditions): array
    {
        $clean = [];

        foreach (array_slice(is_array($conditions) ? $conditions : [], 0, 10) as $condition) {
            if (! is_array($condition)) {
                continue;
            }

            $kind = $condition['kind'] ?? null;

            if ($kind === 'language') {
                $locales = array_values(array_unique(array_filter(is_array($condition['locales'] ?? null) ? $condition['locales'] : [], fn (mixed $locale): bool => is_string($locale) && preg_match('/^[a-z]{2}$/', $locale) === 1)));

                if ($locales !== []) {
                    $clean[] = ['kind' => 'language', 'locales' => $locales];
                }
            } elseif ($kind === 'date') {
                $from = is_string($condition['from'] ?? null) && preg_match(self::DATE, $condition['from']) === 1 ? $condition['from'] : '';
                $to = is_string($condition['to'] ?? null) && preg_match(self::DATE, $condition['to']) === 1 ? $condition['to'] : '';

                if ($from !== '' || $to !== '') {
                    $clean[] = ['kind' => 'date', 'from' => $from, 'to' => $to];
                }
            } elseif ($kind === 'field') {
                $key = $condition['key'] ?? null;

                if (is_string($key) && preg_match('/^[a-z][a-z0-9_.]{0,80}$/', $key) === 1) {
                    $clean[] = ['kind' => 'field', 'key' => $key, 'op' => ($condition['op'] ?? null) === 'empty' ? 'empty' : 'filled'];
                }
            }
        }

        return $clean;
    }

    /** @param  array<string, mixed>  $node */
    public static function pass(array $node, RenderContext $context): bool
    {
        if ($context->editor) {
            return true;
        }

        foreach (self::clean($node['conditions'] ?? null) as $condition) {
            $ok = match ($condition['kind']) {
                'language' => $context->locale === '' || in_array($context->locale, (array) $condition['locales'], true),
                'date' => $context->now === ''
                    || (($condition['from'] === '' || strcmp($context->now, (string) $condition['from']) >= 0)
                        && ($condition['to'] === '' || strcmp($context->now, (string) $condition['to']) < 0)),
                'field' => (trim($context->data[(string) $condition['key']]['value'] ?? '') !== '') === ($condition['op'] === 'filled'),
                default => true,
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * The next moment a date condition in the trees flips, after now: the
     * stored pages have to go then.
     *
     * @param  list<array<string, mixed>>  $tree
     */
    public static function nextChange(array $tree, string $now): ?string
    {
        $next = null;

        foreach ($tree as $node) {
            foreach (self::clean($node['conditions'] ?? null) as $condition) {
                if ($condition['kind'] !== 'date') {
                    continue;
                }

                foreach ([(string) $condition['from'], (string) $condition['to']] as $moment) {
                    if ($moment !== '' && strcmp($moment, $now) > 0 && ($next === null || strcmp($moment, $next) < 0)) {
                        $next = $moment;
                    }
                }
            }

            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];
            $child = self::nextChange($children, $now);

            if ($child !== null && ($next === null || strcmp($child, $next) < 0)) {
                $next = $child;
            }
        }

        return $next;
    }
}
