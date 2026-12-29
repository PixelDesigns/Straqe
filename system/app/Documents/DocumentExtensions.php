<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Views\ModulePage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Where the part for the shop (Documents\Shop) joins in; the library itself does not know it. */
final class DocumentExtensions
{
    /** @var array<string, Closure(Request, string): (ModulePage|Response|null)> */
    private array $pages = [];

    /** @var array<string, Closure(string): array<string, string>> */
    private array $scopes = [];

    /** @var (Closure(string): ?array{id: string, title: string})|null */
    private ?Closure $products = null;

    /** @var (Closure(string, string): void)|null */
    private ?Closure $tie = null;

    /** @var array<string, true> the pages that show their documents with an element */
    private array $placed = [];

    public function place(string $entryId): void
    {
        $this->placed[$entryId] = true;
    }

    public function isPlaced(string $entryId): bool
    {
        return isset($this->placed[$entryId]);
    }

    /** @param Closure(Request, string): (ModulePage|Response|null) $page "/dokumentum/{prefix}/{the rest}" */
    public function addPage(string $prefix, Closure $page): void
    {
        $this->pages[$prefix] = $page;
    }

    public function page(Request $request, string $rest): ModulePage|Response|null
    {
        [$prefix, $rest] = [...explode('/', $rest, 2), ''];

        return isset($this->pages[$prefix]) ? $this->pages[$prefix]($request, $rest) : null;
    }

    /**
     * A list by something the library does not know ("product-{id}").
     *
     * @param  Closure(string): array<string, string>  $documents  what to say of each document, by its id
     */
    public function addScope(string $prefix, Closure $documents): void
    {
        $this->scopes[$prefix] = $documents;
    }

    /** @return array<string, string>|null null: no such list */
    public function scope(string $prefix, string $id): ?array
    {
        return isset($this->scopes[$prefix]) ? $this->scopes[$prefix]($id) : null;
    }

    /**
     * @param  Closure(string): ?array{id: string, title: string}  $find  by the name of a file
     * @param  Closure(string, string): void  $tie  a document to one of those
     */
    public function useProducts(Closure $find, Closure $tie): void
    {
        $this->products = $find;
        $this->tie = $tie;
    }

    public function tie(string $documentId, string $productId): void
    {
        $this->tie === null ?: ($this->tie)($documentId, $productId);
    }

    /** @return array{id: string, title: string}|null */
    public function product(string $name): ?array
    {
        return $this->products === null ? null : ($this->products)($name);
    }

    public function hasProducts(): bool
    {
        return $this->products !== null;
    }
}
