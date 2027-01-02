<?php

declare(strict_types=1);

namespace App\Builder\Styles;

/** Breakpoints, states and the CSS properties the builder offers (resources/builder/config.json). */
final class StyleCatalog
{
    /** @var array{breakpoints: list<array{key: string, max: int}>, states: list<string>, baseSelectors: list<string>, styleParts: list<string>, units: list<string>, properties: list<array{name: string, group: string, kind: string, values?: list<string>}>, motion: array{eases: array<string, string>, speeds: array<string, string>, distances: array<string, string>, transitions: array<string, string>, fogs: array<string, string>}}|null */
    private ?array $config = null;

    /** @var array<string, array{family: string, fallback: string, weight: string, faces: list<array{style: string, file: string, range: string}>}>|null */
    private ?array $fonts = null;

    /** @var array<string, array{name: string, group: string, kind: string, values?: list<string>}>|null kept: asked for every style of every element */
    private ?array $properties = null;

    public function __construct(private readonly string $file) {}

    /**
     * The fonts that come with the system (public/assets/fonts, resources/builder/fonts.json):
     * a design uses one by its key, without uploading anything.
     *
     * @return array<string, array{family: string, fallback: string, weight: string, faces: list<array{style: string, file: string, range: string}>}>
     */
    public function fonts(): array
    {
        if ($this->fonts === null) {
            /** @var array<string, array{family: string, fallback: string, weight: string, faces: list<array{style: string, file: string, range: string}>}> $read */
            $read = json_decode((string) file_get_contents(dirname($this->file).'/fonts.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->fonts = $read;
        }

        return $this->fonts;
    }

    /** @return list<array{key: string, max: int}> */
    public function breakpoints(): array
    {
        return $this->config()['breakpoints'];
    }

    /** @return list<string> elements the design system can style (body, h1 …), in their order */
    public function baseSelectors(): array
    {
        return $this->config()['baseSelectors'];
    }

    /**
     * Parts of the elements with a style of their own on the Design page
     * (the fields of a form): their class is ".b-{part}".
     *
     * @return list<string>
     */
    public function styleParts(): array
    {
        return $this->config()['styleParts'];
    }

    /** @return list<string> */
    public function states(): array
    {
        return $this->config()['states'];
    }

    /** @return array<string, array{name: string, group: string, kind: string, values?: list<string>}> in the order of the file */
    public function properties(): array
    {
        return $this->properties ??= array_column($this->config()['properties'], null, 'name');
    }

    /**
     * "base", ":hover", "@tablet", "@tablet:hover" … in the order they are written.
     *
     * @return list<string>
     */
    public function variantKeys(): array
    {
        $keys = ['base', ...$this->states()];

        foreach ($this->breakpoints() as $breakpoint) {
            $keys[] = "@{$breakpoint['key']}";

            foreach ($this->states() as $state) {
                $keys[] = "@{$breakpoint['key']}{$state}";
            }
        }

        return $keys;
    }

    /**
     * The same for the pieces of an element ("title/base", "title/:hover" …).
     *
     * @param  list<array{key: string, selector: string}>  $parts
     * @return list<string>
     */
    public function keysOf(array $parts): array
    {
        $keys = $this->variantKeys();

        return [...$keys, ...array_merge(...array_map(fn (array $part): array => array_map(fn (string $key): string => "{$part['key']}/{$key}", $keys), $parts))];
    }

    /** @return array{eases: array<string, string>, speeds: array<string, string>, distances: array<string, string>, transitions: array<string, string>, fogs: array<string, string>} the movements of a whole site (D-145) */
    public function motion(): array
    {
        return $this->config()['motion'];
    }

    /** @return array{breakpoints: list<array{key: string, max: int}>, states: list<string>, baseSelectors: list<string>, styleParts: list<string>, units: list<string>, properties: list<array{name: string, group: string, kind: string, values?: list<string>}>, motion: array{eases: array<string, string>, speeds: array<string, string>, distances: array<string, string>, transitions: array<string, string>, fogs: array<string, string>}} */
    private function config(): array
    {
        if ($this->config === null) {
            /** @var array{breakpoints: list<array{key: string, max: int}>, states: list<string>, baseSelectors: list<string>, styleParts: list<string>, units: list<string>, properties: list<array{name: string, group: string, kind: string, values?: list<string>}>, motion: array{eases: array<string, string>, speeds: array<string, string>, distances: array<string, string>, transitions: array<string, string>, fogs: array<string, string>}} $read */
            $read = json_decode((string) file_get_contents($this->file), true, flags: JSON_THROW_ON_ERROR);
            $this->config = $read;
        }

        return $this->config;
    }
}
