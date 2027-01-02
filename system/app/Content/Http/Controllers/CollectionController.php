<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Entries\CollectionRules;
use App\Content\Entries\Collections;
use App\Content\Models\Entry;
use App\Content\Models\EntryCollection;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The collections of a list (D-191), and the one an entry is in. */
final readonly class CollectionController
{
    public function __construct(private Collections $collections) {}

    public function update(Request $request, ContentType $contentType): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Collections::mayManage($contentType, $user), 403);
        /** @var array{collections: list<array{id?: string|null, rule?: string|null, name: string, color: string}>} $valid */
        $valid = $request->validate([
            'collections' => ['present', 'list', 'max:'.Collections::MAX],
            'collections.*.id' => ['nullable', 'ulid'],
            // Each automatic one at most once.
            'collections.*.rule' => ['nullable', 'distinct', Rule::in(array_keys(CollectionRules::OF[$contentType->key] ?? []))],
            'collections.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'collections.*.color' => ['required', Rule::in(EntryCollection::COLORS)],
        ], attributes: ['collections.*.name' => __('content.collection_name')]);

        $this->collections->save($contentType, array_map(fn (array $item): array => [
            'id' => isset($item['id']) ? strtolower($item['id']) : null,
            'rule' => $item['rule'] ?? null,
            'name' => $item['name'],
            'color' => $item['color'],
        ], $valid['collections']));

        return back();
    }

    /** From the editor, at once: it is not part of the text, so it needs no saving. */
    public function assign(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize('update', $entry);
        $this->collections->assign([$entry->id], self::chosen($request, $contentType));

        return back();
    }

    /** The collection asked for; null takes the entries out of theirs. */
    public static function chosen(Request $request, ContentType $type): ?string
    {
        $valid = $request->validate(['collection' => ['present', 'nullable', 'ulid', Rule::exists('entry_collections', 'id')->where('type_key', $type->key)]]);

        return isset($valid['collection']) ? strtolower(Value::string($valid['collection'])) : null;
    }
}
