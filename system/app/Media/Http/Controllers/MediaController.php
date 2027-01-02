<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Media\Http\Requests\MediaUpdateRequest;
use App\Media\Library\FolderService;
use App\Media\Library\MediaPresenter;
use App\Media\Library\MediaQuery;
use App\Media\Library\MediaService;
use App\Media\Library\MediaStorage;
use App\Media\MediaException;
use App\Media\Models\Media;
use App\Media\Models\MediaStatus;
use App\Media\Uploads\ChunkedUpload;
use App\Media\Uploads\FileTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Access is checked by the "can" middleware of the routes. */
class MediaController
{
    public function __construct(
        private readonly MediaService $media,
        private readonly MediaPresenter $presenter,
        private readonly MediaQuery $query,
    ) {}

    public function index(Request $request, FolderService $folders): Response
    {
        return Inertia::render('media/Index', [
            'folders' => $folders->tree(),
            'filters' => $this->filters($request),
            'page' => $this->page($request),
            'upload' => $this->uploadOptions($this->user($request)),
        ]);
    }

    /** The same list for the picker of the editor. */
    public function browse(Request $request, FolderService $folders): JsonResponse
    {
        return response()->json([...$this->page($request), 'folders' => $folders->tree(), 'upload' => $this->uploadOptions($this->user($request))]);
    }

    /** A link to a protected file that works without signing in, until it expires (M11.4). */
    public function share(Request $request, Media $media, ActivityLogger $log): JsonResponse
    {
        abort_unless($media->protected, 422);
        $days = Value::int($request->validate(['days' => ['required', 'integer', 'in:1,7,30']])['days']);
        $expires = now()->addDays($days);
        $url = URL::temporarySignedRoute('media.private', $expires, ['path' => $media->path]);
        $log->log('media.shared', $media, ['name' => $media->filename, 'days' => $days], $this->user($request));

        return response()->json(['url' => $url, 'expires_at' => $expires->toIso8601String()]);
    }

    public function show(Media $media): JsonResponse
    {
        return response()->json($this->presenter->details($media));
    }

    public function update(MediaUpdateRequest $request, Media $media, Settings $settings): JsonResponse
    {
        $this->media->update($media, $request->changes(), $settings->string('site.locale'));

        return response()->json($this->presenter->details($media->refresh()));
    }

    public function destroy(Request $request, Media $media): JsonResponse
    {
        try {
            $this->media->delete($media, $this->user($request), $request->boolean('confirmed'));
        } catch (MediaException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'usages' => $this->presenter->usages($media)], 409);
        }

        return response()->json(['deleted' => [$media->id]]);
    }

    /** Several at once. Those in use are only deleted when "confirmed". */
    public function destroyMany(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['ulid']]);
        $deleted = [];
        $inUse = [];

        foreach (Media::query()->whereKey($request->array('ids'))->get() as $media) {
            try {
                $this->media->delete($media, $this->user($request), $request->boolean('confirmed'));
                $deleted[] = $media->id;
            } catch (MediaException) {
                $inUse[] = $media->filename;
            }
        }

        return response()->json(['deleted' => $deleted, 'in_use' => $inUse]);
    }

    public function move(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['ulid'],
            'folder_id' => ['nullable', 'ulid', Rule::exists('media_folders', 'id')],
        ]);

        $ids = array_values(array_filter($request->array('ids'), is_string(...)));

        return response()->json(['moved' => $this->media->move($ids, Value::text($request->input('folder_id')))]);
    }

    /** Images waiting to be processed are not public yet. */
    public function file(Media $media, MediaStorage $storage): BinaryFileResponse
    {
        $pending = $storage->pendingPath($media);
        $path = is_file($pending) ? $pending : $storage->pathFor($media, $media->path);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => FileTypes::mime($media->extension),
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Asked while images are processed. It also gives the work a push. */
    public function status(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['ulid']]);
        $items = Media::query()->whereKey($request->array('ids'))->get();
        $waiting = $items->first(fn (Media $media): bool => $media->status === MediaStatus::Pending);

        if ($waiting !== null) {
            $this->media->nudge($waiting);
        }

        return response()->json($items->map(fn (Media $media): array => $this->presenter->summary($media))->values());
    }

    /** @return array{folder: string|null, kind: string|null, q: string} */
    private function filters(Request $request): array
    {
        $kind = $request->string('kind')->toString();
        $folder = $request->string('folder')->toString();

        return [
            'folder' => $folder === '' ? null : $folder,
            'kind' => in_array($kind, ['image', 'video', 'audio', 'document', 'font'], true) ? $kind : null,
            'q' => mb_substr(trim($request->string('q')->toString()), 0, 100),
        ];
    }

    /** @return array<string, mixed> */
    private function page(Request $request): array
    {
        $filters = $this->filters($request);
        $kinds = $request->has('kinds')
            ? array_values(array_intersect(['image', 'video', 'audio', 'document', 'font'], Value::strings($request->input('kinds'))))
            : ($filters['kind'] === null ? [] : [$filters['kind']]);

        return $this->query->page($filters['folder'], $kinds, $filters['q'], $request->integer('page', 1), $request->boolean('unused'));
    }

    /** @return array<string, mixed> */
    private function uploadOptions(User $user): array
    {
        return [
            'allowed' => $user->hasCapability('media.upload') ? $this->media->allowedExtensions($user) : [],
            'max_bytes' => $this->media->maxBytes(),
            'chunk_bytes' => ChunkedUpload::CHUNK_BYTES,
            'can' => [
                'upload' => $user->hasCapability('media.upload'),
                'edit' => $user->hasCapability('media.edit'),
                'delete' => $user->hasCapability('media.delete'),
            ],
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
