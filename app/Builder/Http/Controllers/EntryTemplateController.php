<?php

declare(strict_types=1);

namespace App\Builder\Http\Controllers;

use App\Builder\Templates\TemplateChoice;
use App\Content\Entries\EntryLock;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The template an entry picked, saved by its editor together with the entry. */
final readonly class EntryTemplateController
{
    public function __invoke(Request $request, ContentType $contentType, Entry $entry, TemplateChoice $choice, EntryService $entries, EntryLock $lock): JsonResponse
    {
        Gate::authorize('update', $entry);
        /** @var User $user */
        $user = $request->user();
        $request->validate(['template' => ['nullable', 'string', 'size:26']]);
        $template = $request->string('template')->toString();
        $other = $lock->heldByOther($entry, $user);

        if ($other !== null) {
            throw ValidationException::withMessages(['template' => __('content.errors.locked', ['name' => $other->name])]);
        }

        if ($template !== '' && ! $choice->isFor($contentType, $template)) {
            throw ValidationException::withMessages(['template' => __('builder.errors.bad_template')]);
        }

        $entries->setTemplate($entry, $template === '' ? null : $template, $user);

        return response()->json(['template' => $template]);
    }
}
