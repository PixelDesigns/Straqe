<?php

declare(strict_types=1);

namespace App\Content\Embeds;

/**
 * The embeddable things of the modules, by kind ("form"): the Forms module
 * adds its own, the builder shows them (D-085).
 */
final class Embeds
{
    /** @var array<string, EmbedSource> */
    private array $sources = [];

    /**
     * What happened in this request, by "kind:id": the errors of a send
     * to show again, or that it went through.
     *
     * @var array<string, EmbedResult>
     */
    private array $states = [];

    /**
     * What comes under every entry of a type, by its kind (comments under
     * the blog posts); its id is the entry's.
     *
     * @var array<string, list<string>>
     */
    private array $appended = [];

    /** The public address of the page being drawn: a form is sent there, also from the preview. */
    private string $page = '';

    /** The entry whose page is drawn; null on a list, and among what the builder offers. */
    private ?string $entry = null;

    public function at(string $path, ?string $entryId = null): void
    {
        $this->page = $path;
        $this->entry = $entryId;
    }

    public function entry(): ?string
    {
        return $this->entry;
    }

    public function page(): string
    {
        return $this->page;
    }

    public function add(string $kind, EmbedSource $source): void
    {
        $this->sources[$kind] = $source;
    }

    public function source(string $kind): ?EmbedSource
    {
        return $this->sources[$kind] ?? null;
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->sources);
    }

    public function appendTo(string $type, string $kind): void
    {
        $this->appended[$type][] = $kind;
    }

    /** What the modules put under an entry of the type. */
    public function appended(string $type, string $id): string
    {
        return implode('', array_map(fn (string $kind): string => $this->render($kind, $id), $this->appended[$type] ?? []));
    }

    public function render(string $kind, string $id): string
    {
        return $this->source($kind)?->render($id) ?? '';
    }

    public function remember(string $kind, string $id, EmbedResult $result): void
    {
        $this->states["{$kind}:{$id}"] = $result;
    }

    public function state(string $kind, string $id): ?EmbedResult
    {
        return $this->states["{$kind}:{$id}"] ?? null;
    }
}
