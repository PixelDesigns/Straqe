<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Entries\Revisions;
use App\Content\Models\Entry;
use App\Content\Models\EntryRevision;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RevisionController
{
    /** Compares ?revision with ?against, or with the current state. */
    public function index(Request $request, ContentType $contentType, Entry $entry, Revisions $revisions): Response
    {
        Gate::authorize('update', $entry);

        // The list without the contents: two of them are enough to compare.
        $all = $entry->revisions()->with('user:id,name')->get(['id', 'entry_id', 'user_id', 'kind', 'created_at']);
        $chosen = fn (string $name): ?EntryRevision => $all->firstWhere('id', $request->string($name)->toString());
        $selected = ($chosen('revision') ?? $all->first())?->fresh();
        $against = $chosen('against')?->fresh();

        return Inertia::render('content/Revisions', [
            'type' => ['key' => $contentType->key, 'plural' => $contentType->plural],
            'entry' => ['id' => $entry->id, 'title' => $entry->title],
            'revisions' => $all->map(fn (EntryRevision $revision): array => [
                'id' => $revision->id,
                'kind' => $revision->kind->value,
                'user' => $revision->user?->name,
                'created_at' => $revision->created_at->toIso8601String(),
            ]),
            'selected' => $selected?->id,
            'against' => $against?->id,
            'changes' => $selected === null ? [] : $revisions->compare(
                $contentType,
                $selected->snapshot,
                $against === null ? $revisions->snapshot($entry) : $against->snapshot,
                $request->user()?->hasCapability('developer.fields') === true,
            ),
        ]);
    }

    public function restore(Request $request, ContentType $contentType, Entry $entry, EntryRevision $revision, EntryService $entries, EntryLock $lock): RedirectResponse
    {
        Gate::authorize('update', $entry);
        abort_unless($revision->entry_id === $entry->id, 404);
        /** @var User $user */
        $user = $request->user();
        $other = $lock->heldByOther($entry, $user);

        if ($other !== null) {
            throw ValidationException::withMessages(['lock' => __('content.errors.locked', ['name' => $other->name])]);
        }

        $entries->restoreRevision($entry, $revision, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.revision_restored')]);

        return redirect()->route('content.edit', [$contentType->key, $entry]);
    }
}
