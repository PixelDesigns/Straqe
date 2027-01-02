<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Providers\BuilderServiceProvider;
use App\Content\Fields\TextElements;
use App\Content\Fields\TextElementSource;
use App\Core\Models\User;
use App\Core\System\Value;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * The elements a written text can hold (D-175). Only what they say and show:
 * their look comes from the design of the site, so styles, classes, scripts
 * and conditions are dropped here.
 */
final readonly class TextBlocks implements TextElementSource
{
    /** In the order the editor offers them; the groups are those of the builder. */
    public const array TYPES = [
        'accordion', 'testimonials', 'button',
        'image', 'hotspots', 'gallery', 'video', 'video-gallery', 'audio', 'podcast', 'content-slides', 'map',
        'table', 'chart', 'counter', 'countdown', 'timeline', 'rating', 'price-table', 'price-list', 'comparison', 'cookie-list',
        'form', 'booking-form', 'event-list', 'documents', 'document', 'global-section',
    ];

    /** What the opened part of an item can hold. */
    private const array INSIDE = ['accordion-item' => ['text', 'richtext']];

    private const int MAX_ITEMS = 200;

    public function __construct(private ElementRegistry $elements, private BlockText $words) {}

    public function allows(User $user): bool
    {
        return $user->hasCapability(BuilderServiceProvider::CONTENT) || $user->hasCapability('developer.builder');
    }

    /** @return list<string> the types on offer, with the site's own elements */
    public function types(): array
    {
        return [...array_values(array_filter(self::TYPES, fn (string $type): bool => $this->elements->find($type) !== null)), ...array_keys($this->elements->site())];
    }

    public function problem(array $node): ?string
    {
        $plain = $this->plain($node, $this->types());

        try {
            $plain === null ? null : $this->check($plain);
        } catch (ValidationException $wrong) {
            return $wrong->validator->errors()->first();
        }

        return null;
    }

    public function clean(array $node): ?array
    {
        $plain = $this->plain($node, $this->types());

        try {
            return $plain === null ? null : $this->check($plain);
        } catch (ValidationException) {
            return null;
        }
    }

    public function mediaIds(array $node): array
    {
        $clean = $this->plain($node, $this->types());

        return $clean === null ? [] : BlockTree::mediaIds([$clean]);
    }

    public function texts(array $node, Closure $visit): array
    {
        return $this->words->tree([$node], fn (array $where, string $text, bool $isHtml): string => $visit($text, $isHtml))[0] ?? $node;
    }

    /**
     * The elements in every text of an entry, checked again: a text saved
     * while the builder was off was not.
     *
     * @param  array<mixed>  $fields
     * @return list<array<string, mixed>>
     */
    public function ofFields(array $fields): array
    {
        $found = [];

        array_walk_recursive($fields, function (mixed $value) use (&$found): void {
            foreach (is_string($value) && TextElements::has($value) ? TextElements::find($value) : [] as $node) {
                $clean = $this->clean($node);

                if ($clean !== null) {
                    $found[Value::string($clean['id'])] = $clean;
                }
            }
        });

        return array_values($found);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     *
     * @throws ValidationException
     */
    private function check(array $node): ?array
    {
        $tree = app(BlockValidator::class)->validate([$node]);

        // As the database would give it back: plain arrays.
        /** @var array<string, mixed>|null */
        return $tree === [] ? null : $this->plain((array) json_decode((string) json_encode($tree[0]), true), $this->types());
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<string>  $types
     * @return array<string, mixed>|null
     */
    private function plain(array $node, array $types): ?array
    {
        $type = $node['type'] ?? null;
        $definition = is_string($type) && in_array($type, $types, true) ? $this->elements->find($type) : null;

        if ($definition === null) {
            return null;
        }

        $plain = ['id' => $node['id'] ?? '', 'type' => $definition->type, 'settings' => is_array($node['settings'] ?? null) ? $node['settings'] : []];

        if (is_array($node['a11y'] ?? null) && $node['a11y'] !== []) {
            $plain['a11y'] = $node['a11y'];
        }

        $inside = $definition->item !== null ? [$definition->item] : (self::INSIDE[$definition->type] ?? []);

        if ($inside !== []) {
            $children = array_slice(array_filter(is_array($node['children'] ?? null) ? $node['children'] : [], is_array(...)), 0, self::MAX_ITEMS);
            $plain['children'] = array_values(array_filter(array_map(fn (array $child): ?array => $this->plain($child, $inside), $children)));
        }

        return $plain;
    }
}
