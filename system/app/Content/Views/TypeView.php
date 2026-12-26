<?php

declare(strict_types=1);

namespace App\Content\Views;

use App\Content\Models\Entry;
use Closure;

/**
 * What a module shows of a content type to the visitors, beside its fields:
 * the price and the picker of a product. The builder, the built-in looks,
 * search engines and the API ask here, so none of them knows the module.
 *
 * Values of the kind "module" are the module's own HTML, for the elements
 * with a "module" setting (product-price); the others are ordinary dynamic
 * data. Every key starts with the module's name: "shop.price".
 */
interface TypeView
{
    /** @param list<Entry> $entries about to be shown in a list: read what they need at once */
    public function prepare(array $entries): void;

    /**
     * @param  bool  $whole  false for one of a list
     * @return list<array{key: string, label: string, kind: string}>
     */
    public function sources(bool $whole): array;

    /**
     * @param  bool  $whole  false in a list, where the costly ones are left out
     * @return array<string, array{kind: string, value: string}>
     */
    public function values(Entry $entry, bool $whole): array;

    /** @return list<array{key: string, label: string, kind: string}> for the list templates */
    public function listSources(): array;

    /**
     * @param  string  $address  of the first page of the list, without what was asked
     * @param  string|null  $termId  the term whose entries are listed
     * @return array<string, array{kind: string, value: string}>
     */
    public function listValues(string $address, ?string $termId, Listing $listing): array;

    /** @param array<mixed> $query of the address */
    public function listing(array $query): Listing;

    /**
     * The top of an entry's page without a template, in the place of its title.
     *
     * @return array{html: string, fields: list<string>} also the fields it already shows
     */
    public function page(Entry $entry): array;

    /**
     * A list without a template.
     *
     * @param  list<Entry>  $entries
     */
    public function cards(array $entries): string;

    /**
     * @param  Closure(string): string  $absolute  makes an address of the site whole
     * @return array<string, mixed>|null a schema.org node
     */
    public function schema(Entry $entry, string $url, Closure $absolute): ?array;

    /** @return array<string, mixed> more keys of the entry in the API: only what a visitor sees as well */
    public function api(Entry $entry): array;
}
