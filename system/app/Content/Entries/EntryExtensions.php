<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use Closure;

/**
 * Lets higher layers add to the entries without the content layer knowing
 * them (spec 5.1): buttons and panels in the editor, columns in the list,
 * files they use beside the fields.
 */
final class EntryExtensions
{
    /** @var list<Closure(ContentType, Entry, User): (array{label: string, help: string, url: string, icon: string, external?: bool}|null)> */
    private array $editorActions = [];

    /** @var list<array{string, Closure(ContentType, Entry, User): (array<string, mixed>|null)}> */
    private array $editorPanels = [];

    /** @var list<Closure(ContentType, Entry, User): (array{label: string, url: string, icon: string}|null)> */
    private array $listActions = [];

    /** @var list<array{string, array<string, string>, Closure(list<Entry>): array<string, array<string, string>>}> */
    private array $listColumns = [];

    /** @var list<Closure(Entry): array<string, list<string>>> */
    private array $mediaReferences = [];

    /** @param Closure(ContentType, Entry, User): (array{label: string, help: string, url: string, icon: string, external?: bool}|null) $action */
    public function addEditorAction(Closure $action): void
    {
        $this->editorActions[] = $action;
    }

    /** @return list<array{label: string, help: string, url: string, icon: string, external?: bool}> */
    public function editorActions(ContentType $type, Entry $entry, User $user): array
    {
        return array_values(array_filter(array_map(fn (Closure $action): ?array => $action($type, $entry, $user), $this->editorActions)));
    }

    /**
     * A panel in the editor, saved together with the entry by its own request.
     *
     * @param  string  $component  key in resources/js/components/content/panels.ts
     * @param  Closure(ContentType, Entry, User): (array<string, mixed>|null)  $data
     */
    public function addEditorPanel(string $component, Closure $data): void
    {
        $this->editorPanels[] = [$component, $data];
    }

    /** @return list<array{component: string, data: array<string, mixed>}> */
    public function editorPanels(ContentType $type, Entry $entry, User $user): array
    {
        $panels = [];

        foreach ($this->editorPanels as [$component, $data]) {
            $found = $data($type, $entry, $user);

            if ($found !== null) {
                $panels[] = ['component' => $component, 'data' => $found];
            }
        }

        return $panels;
    }

    /**
     * A button in the rows of the list. Only called for entries the user may edit.
     *
     * @param  Closure(ContentType, Entry, User): (array{label: string, url: string, icon: string}|null)  $action
     */
    public function addListAction(Closure $action): void
    {
        $this->listActions[] = $action;
    }

    /** @return list<array{label: string, url: string, icon: string}> */
    public function listActions(ContentType $type, Entry $entry, User $user): array
    {
        return array_values(array_filter(array_map(fn (Closure $action): ?array => $action($type, $entry, $user), $this->listActions)));
    }

    /**
     * @param  array<string, string>  $labels  lang keys by column key
     * @param  Closure(list<Entry>): array<string, array<string, string>>  $values  by entry id, then by column key
     */
    public function addListColumns(string $type, array $labels, Closure $values): void
    {
        $this->listColumns[] = [$type, $labels, $values];
    }

    /** @return list<array{key: string, label: string}> */
    public function listColumns(string $type): array
    {
        $columns = [];

        foreach ($this->listColumns as [$for, $labels]) {
            foreach ($for === $type ? $labels : [] as $key => $label) {
                $columns[] = ['key' => $key, 'label' => (string) __($label)];
            }
        }

        return $columns;
    }

    /**
     * @param  list<Entry>  $entries
     * @return array<string, array<string, string>>
     */
    public function listValues(string $type, array $entries): array
    {
        $rows = [];

        foreach ($this->listColumns as [$for, , $values]) {
            foreach ($for === $type ? $values($entries) : [] as $id => $row) {
                $rows[$id] = [...$rows[$id] ?? [], ...$row];
            }
        }

        return $rows;
    }

    /** @param Closure(Entry): array<string, list<string>> $references media ids by a key of their own */
    public function addMediaReferences(Closure $references): void
    {
        $this->mediaReferences[] = $references;
    }

    /** @return array<string, list<string>> */
    public function mediaReferences(Entry $entry): array
    {
        return array_merge([], ...array_map(fn (Closure $references): array => $references($entry), $this->mediaReferences));
    }
}
