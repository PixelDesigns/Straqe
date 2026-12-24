<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * What an element tells assistive technology beside its content (D-138):
 * a name (aria-label, or the element that names it), a description, a
 * role, or that it is decoration. Kept on the node as "a11y"; every element
 * type says in its element.json which of these make sense for it. The same
 * as builder/accessibility.ts.
 */
final class Accessibility
{
    public const array OPTIONS = ['label', 'labelledby', 'describedby', 'role', 'hidden'];

    /** Roles a block of content can sensibly take; "none" takes its own meaning away. */
    public const array ROLES = ['region', 'group', 'navigation', 'complementary', 'search', 'form', 'list', 'figure', 'note', 'status', 'alert', 'none'];

    /** A name works on these only with a role: they get "group" when none is chosen. */
    private const array NAMELESS_TAGS = ['div', 'span'];

    private const int MAX_LABEL = 200;

    /**
     * @param  list<string>  $allowed  what the element type offers
     * @return array{label?: string, labelledby?: string, describedby?: string, role?: string, hidden?: true}
     */
    public static function clean(mixed $value, array $allowed): array
    {
        if (! is_array($value)) {
            return [];
        }

        $clean = [];
        $label = is_string($value['label'] ?? null) ? trim($value['label']) : '';

        if (in_array('label', $allowed, true) && $label !== '') {
            $clean['label'] = mb_substr($label, 0, self::MAX_LABEL);
        }

        foreach (['labelledby', 'describedby'] as $key) {
            if (in_array($key, $allowed, true) && is_string($value[$key] ?? null) && Html::isCssId($value[$key])) {
                $clean[$key] = $value[$key];
            }
        }

        if (in_array('role', $allowed, true) && in_array($value['role'] ?? null, self::ROLES, true)) {
            $clean['role'] = (string) $value['role'];
        }

        if (in_array('hidden', $allowed, true) && ($value['hidden'] ?? false) === true) {
            $clean['hidden'] = true;
        }

        return $clean;
    }

    /**
     * The attributes of the element's own tag.
     *
     * @param  list<string>  $allowed
     */
    public static function attributes(mixed $value, array $allowed, string $tag): string
    {
        $set = self::clean($value, $allowed);

        if ($set === []) {
            return '';
        }

        $named = isset($set['label']) || isset($set['labelledby']);
        $role = $set['role'] ?? ($named && in_array('role', $allowed, true) && in_array($tag, self::NAMELESS_TAGS, true) ? 'group' : null);

        return ($role === null ? '' : " role=\"{$role}\"")
            .(isset($set['label']) ? ' aria-label="'.Html::escape($set['label']).'"' : '')
            .(isset($set['labelledby']) ? " aria-labelledby=\"{$set['labelledby']}\"" : '')
            .(isset($set['describedby']) ? " aria-describedby=\"{$set['describedby']}\"" : '')
            .(isset($set['hidden']) ? ' aria-hidden="true"' : '');
    }
}
