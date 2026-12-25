<?php

declare(strict_types=1);

namespace App\Events\Http\Controllers;

use App\Content\Entries\EntryLock;
use App\Content\Models\Entry;
use App\Core\Models\User;
use App\Events\ProgramFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The program of an event out to a table and back (the panel of the editor). */
final readonly class ProgramController
{
    public function __construct(private ProgramFile $file) {}

    public function export(Entry $event): StreamedResponse
    {
        Gate::authorize('update', $event);

        return response()->streamDownload(function () use ($event): void {
            $out = fopen('php://output', 'w');

            if ($out !== false) {
                $this->file->write($event, $out);
                fclose($out);
            }
        }, "program-{$event->slug}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request, Entry $event, EntryLock $lock): JsonResponse
    {
        Gate::authorize('update', $event);
        $request->validate(['file' => ['required', 'file', 'max:1024', 'extensions:csv,txt', 'mimetypes:text/plain,text/csv,application/csv,text/x-csv'], 'replace' => ['required', 'boolean']]);
        /** @var User $user */
        $user = $request->user();
        $other = $lock->heldByOther($event, $user);

        if ($other !== null) {
            throw ValidationException::withMessages(['file' => __('content.errors.locked', ['name' => $other->name])]);
        }

        /** @var UploadedFile $file */
        $file = $request->file('file');

        return response()->json($this->file->read($event, (string) file_get_contents($file->getRealPath()), $request->boolean('replace'), $user));
    }
}
