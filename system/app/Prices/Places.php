<?php

declare(strict_types=1);

namespace App\Prices;

use App\Content\Fields\TextElements;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where the prices of the list stand: in the texts and elements of any
 * entry, and what another module adds (the products of the shop).
 *
 * @phpstan-type Place array{title: string, type: string, url: string}
 */
#[Singleton]
final class Places
{
    private const array COLUMNS = ['title', 'fields', 'blocks', 'seo', 'page'];

    /** @var list<Closure(): array<string, list<Place>>> */
    private array $sources = [];

    public function __construct(private readonly SchemaRepository $schema, private readonly PriceList $prices) {}

    /** @param Closure(): array<string, list<Place>> $places by the id of the price */
    public function add(Closure $places): void
    {
        $this->sources[] = $places;
    }

    /** @return array<string, list<Place>> by the id of the price */
    public function all(): array
    {
        $found = [];
        // Of the draft too: a new price can stand somewhere already.
        $groups = [...$this->prices->groups(), ...($this->prices->draft()->items ?? [])];
        $types = $this->schema->get();

        Entry::query()->whereNot('status', EntryStatus::Trash)
            ->where(function (Builder $query): void {
                foreach (self::COLUMNS as $column) {
                    $query->orWhere($column, 'like', '%{price.%')->orWhere($column, 'like', '%'.PriceEmbed::KIND.'%');
                }
            })
            ->select(['id', 'type', ...self::COLUMNS])->lazyById(50)
            ->each(function (Entry $entry) use (&$found, $groups, $types): void {
                $ids = [];
                self::read([$entry->title, $entry->fields, $entry->blocks, $entry->seo, $entry->page], $ids, $groups);

                foreach (array_keys($ids) as $id) {
                    $found[$id][] = ['title' => $entry->title, 'type' => $types->type($entry->type)->singular ?? $entry->type, 'url' => route('content.edit', [$entry->type, $entry->id], false)];
                }
            });

        foreach ($this->sources as $source) {
            foreach ($source() as $id => $places) {
                $found[$id] = [...$found[$id] ?? [], ...$places];
            }
        }

        return $found;
    }

    /**
     * @param  array<string, true>  $ids
     * @param  list<array{id: string, name: array<string, string>, items: list<array{id: string}>}>  $groups
     */
    private static function read(mixed $value, array &$ids, array $groups): void
    {
        if (is_string($value)) {
            preg_match_all('/\{price\.([a-z][a-z0-9_]{0,39})\}/', $value, $match);
            $ids += array_fill_keys($match[1], true);

            // An element inside a written text (D-175).
            if (str_contains($value, PriceEmbed::KIND) && str_contains($value, 'data-element')) {
                TextElements::map($value, function (array $node) use (&$ids, $groups): string {
                    self::read($node, $ids, $groups);

                    return '';
                });
            }

            return;
        }

        if (! is_array($value)) {
            return;
        }

        // The element that lists a group, or all of them.
        if (($value['type'] ?? null) === PriceEmbed::KIND && is_array($value['settings'] ?? null)) {
            $list = $value['settings']['list'] ?? null;

            foreach ($groups as $group) {
                $ids += $list === PriceEmbed::ALL || $list === $group['id'] ? array_fill_keys(array_column($group['items'], 'id'), true) : [];
            }
        }

        foreach ($value as $part) {
            self::read($part, $ids, $groups);
        }
    }
}
