<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Core\Models\User;
use App\Media\Library\MediaPresenter;
use App\Media\Library\MediaService;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Uploads\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Start, parts, finish (ChunkedUpload). Every refusal is a 422 with a readable message. */
class MediaUploadController
{
    public function __construct(private readonly MediaService $media, private readonly MediaPresenter $presenter) {}

    public function start(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:0'],
            'folder_id' => ['nullable', 'ulid'],
            'replace' => ['nullable', 'ulid', Rule::exists('media', 'id')],
        ]);
        $replacing = $request->filled('replace') ? Media::query()->find($request->string('replace')->toString()) : null;

        if ($replacing !== null) {
            Gate::authorize('media.edit');
        }

        return $this->attempt(fn (): array => ['token' => $this->media->startUpload(
            $this->user($request),
            $request->string('name')->toString(),
            $request->integer('size'),
            $request->filled('folder_id') ? $request->string('folder_id')->toString() : null,
            $replacing,
        )]);
    }

    public function chunk(Request $request, string $token): JsonResponse
    {
        $offset = $request->query('offset');

        if (! is_string($offset) || ! ctype_digit($offset) || strlen($request->getContent()) > ChunkedUpload::CHUNK_BYTES) {
            return response()->json(['message' => __('media.errors.upload_broken')], 422);
        }

        return $this->attempt(fn (): array => ['received' => $this->media->receive($this->user($request), $token, (int) $offset, $request->getContent())]);
    }

    public function finish(Request $request, string $token): JsonResponse
    {
        return $this->attempt(function () use ($request, $token): array {
            ['media' => $media, 'duplicate' => $duplicate] = $this->media->finishUpload($this->user($request), $token);

            return ['media' => $this->presenter->summary($media), 'duplicate' => $duplicate];
        });
    }

    /** @param callable(): array<string, mixed> $action */
    private function attempt(callable $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (MediaException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
