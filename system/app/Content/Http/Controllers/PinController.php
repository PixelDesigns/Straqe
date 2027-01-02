<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pinned entries (M11.5): each user pins what they edit often, and finds it
 * on the dashboard. The dashboard (core) asks for them here, so the core
 * does not need to know the content layer.
 */
final readonly class PinController
{
    public const int MAX = 20;

    /** The user's pins that still exist and that they may edit. */
    public function index(Request $request, SchemaRepository $schema): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $types = $schema->get()->types;
        $entries = Entry::query()->join('entry_pins', 'entry_pins.entry_id', '=', 'entries.id')
            ->where('entry_pins.user_id', $user->id)
            ->whereNot('status', 'trash')
            ->orderByDesc('entry_pins.created_at')
            ->get(['entries.id', 'entries.type', 'entries.title', 'entries.status', 'entries.updated_at', 'entries.locale', 'entries.author_id', 'entries.translation_group']);

        return response()->json(['data' => $entries
            ->filter(fn (Entry $entry): bool => isset($types[$entry->type]) && $user->can('update', $entry))
            ->map(fn (Entry $entry): array => [
                'id' => $entry->id,
                'title' => $entry->title,
                'type' => $types[$entry->type]->singular,
                'status' => $entry->status->value,
                'url' => route('content.edit', [$entry->type, $entry->id], false),
            ])->values()]);
    }

    public function toggle(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        Gate::authorize('update', $entry);
        /** @var User $user */
        $user = $request->user();
        $pins = DB::table('entry_pins')->where('user_id', $user->id);
        $pinned = (clone $pins)->where('entry_id', $entry->id)->exists();

        if ($pinned) {
            (clone $pins)->where('entry_id', $entry->id)->delete();
        } elseif ((clone $pins)->count() < self::MAX) {
            DB::table('entry_pins')->insert(['user_id' => $user->id, 'entry_id' => $entry->id, 'created_at' => now()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __($pinned ? 'content.unpinned' : 'content.pinned')]);

        return back();
    }
}
