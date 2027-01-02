<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Builder\Elements\ElementRegistry;
use App\Content\Conditions\Conditions as Rules;
use App\Content\Conditions\Facts;
use App\Core\System\Value;

/**
 * The display conditions of the elements (M12.3, D-166): what does not hold
 * is not drawn at all. The rules are the content's (Content\Conditions).
 *
 * Before a page is drawn prune() takes out what its visitor must not see,
 * so neither its styles, its pictures nor its search data reach the page;
 * what depends on an entry of a list is decided when that is drawn. On the
 * builder's canvas every element shows, so it can be edited.
 */
final readonly class Conditions
{
    public function __construct(private ElementRegistry $elements) {}

    /** @return list<array<string, mixed>> */
    public static function clean(mixed $conditions): array
    {
        return Rules::clean($conditions);
    }

    /** @param  array<string, mixed>  $node */
    public static function pass(array $node, RenderContext $context): bool
    {
        return $context->editor || ! isset($node['conditions'])
            || Rules::hold($node['conditions'], new Facts(null, $context->locale, $context->now, $context->data));
    }

    /**
     * The trees without what this visitor must not see.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    public function prune(array $tree, Facts $facts): array
    {
        $kept = [];

        foreach ($tree as $node) {
            if (isset($node['conditions'])) {
                $open = Rules::reduce($node['conditions'], $facts);

                if ($open === false) {
                    continue;
                }

                if ($open === true) {
                    unset($node['conditions']);
                } else {
                    $node['conditions'] = $open;
                }
            }

            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];

            if ($children !== []) {
                // Inside a list the data is that of its entries.
                $node['children'] = $this->prune($children, $this->repeats($node) ? $facts->withData(null) : $facts);
            }

            $kept[] = $node;
        }

        return $kept;
    }

    /**
     * The kinds of the conditions anywhere in the trees.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<string>
     */
    public static function kinds(array $tree): array
    {
        $kinds = [];

        foreach ($tree as $node) {
            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];
            array_push($kinds, ...(isset($node['conditions']) ? Rules::kinds($node['conditions']) : []), ...self::kinds($children));
        }

        return array_values(array_unique($kinds));
    }

    /**
     * The global sections that repeat inside a list: their data is that of its entries.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<string>
     */
    public function repeated(array $tree, bool $isInside = false): array
    {
        $ids = [];

        foreach ($tree as $node) {
            $section = Value::array($node['settings'] ?? null)['section'] ?? null;

            if ($isInside && ($node['type'] ?? null) === 'global-section' && is_string($section)) {
                $ids[] = $section;
            }

            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];
            array_push($ids, ...$this->repeated($children, $isInside || $this->repeats($node)));
        }

        return array_values(array_unique($ids));
    }

    /** @param array<string, mixed> $node */
    private function repeats(array $node): bool
    {
        $definition = $this->elements->find(Value::string($node['type'] ?? ''));

        return $definition !== null && ($definition->loop || $definition->slides || $definition->rows !== null);
    }

    /**
     * The next moment a condition in the trees may turn, after now: the
     * stored pages have to go then.
     *
     * @param  list<array<string, mixed>>  $tree
     */
    public static function nextChange(array $tree, string $now): ?string
    {
        $next = null;

        foreach ($tree as $node) {
            /** @var list<array<string, mixed>> $children */
            $children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];

            foreach ([isset($node['conditions']) ? Rules::nextChange($node['conditions'], $now) : null, self::nextChange($children, $now)] as $moment) {
                if ($moment !== null && ($next === null || strcmp($moment, $next) < 0)) {
                    $next = $moment;
                }
            }
        }

        return $next;
    }
}
