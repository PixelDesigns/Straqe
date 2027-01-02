<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\System\Value;
use App\Media\Library\FolderService;
use App\Media\MediaException;
use App\Media\Models\MediaFolder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaFolderController
{
    public function __construct(private readonly FolderService $folders) {}

    public function store(Request $request): JsonResponse
    {
        $this->validate($request);

        return $this->attempt(function () use ($request): void {
            $this->folders->create($request->string('name')->trim()->toString(), Value::text($request->input('parent_id')));
        });
    }

    public function update(Request $request, MediaFolder $folder): JsonResponse
    {
        $this->validate($request);

        return $this->attempt(function () use ($request, $folder): void {
            $this->folders->update($folder, $request->string('name')->trim()->toString(), Value::text($request->input('parent_id')));
        });
    }

    /** "Védett mappa" on or off (M11.4): the files move out of or back into the public folder. */
    public function protect(Request $request, MediaFolder $folder, ActivityLogger $log): JsonResponse
    {
        $protected = (bool) $request->validate(['protected' => ['required', 'boolean']])['protected'];
        $this->folders->setProtected($folder, $protected);
        $log->log($protected ? 'media.folder_protected' : 'media.folder_unprotected', null, ['name' => $folder->name]);

        return response()->json(['folders' => $this->folders->tree()]);
    }

    public function destroy(MediaFolder $folder): JsonResponse
    {
        $this->folders->delete($folder);

        return response()->json(['folders' => $this->folders->tree()]);
    }

    private function validate(Request $request): void
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'ulid'],
        ]);
    }

    private function attempt(callable $action): JsonResponse
    {
        try {
            $action();
        } catch (MediaException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['parent_id' => [$exception->getMessage()]]], 422);
        }

        return response()->json(['folders' => $this->folders->tree()]);
    }
}
