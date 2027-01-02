<?php

declare(strict_types=1);

namespace App\Documents\Http\Controllers;

use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Documents\DocumentAccess;
use App\Documents\DocumentException;
use App\Documents\DocumentPanel;
use App\Documents\DocumentService;
use App\Documents\Files\FileLanguages;
use App\Documents\Files\QrCode;
use App\Documents\Models\Release;
use App\Documents\Storefront\DocumentPages;
use App\Media\MediaException;
use App\Media\Uploads\ChunkedUpload;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The files, the releases and the rules of a document, from the panel of its editor. */
final readonly class DocumentController
{
    public function __construct(private DocumentService $documents, private DocumentPanel $panel, private DocumentAccess $access) {}

    public function startUpload(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:0']]);

        return $this->attempt(fn (): array => ['token' => $this->documents->startUpload(self::user($request), Value::string($input['name']), Value::int($input['size']))]);
    }

    public function chunk(Request $request, Entry $document, string $token): JsonResponse
    {
        Gate::authorize('update', $document);
        $offset = $request->query('offset');

        if (! is_string($offset) || ! ctype_digit($offset) || strlen($request->getContent()) > ChunkedUpload::CHUNK_BYTES) {
            return response()->json(['message' => __('media.errors.upload_broken')], 422);
        }

        return $this->attempt(fn (): array => ['received' => $this->documents->receive(self::user($request), $token, (int) $offset, $request->getContent())]);
    }

    public function finishUpload(Request $request, Entry $document, string $token): JsonResponse
    {
        Gate::authorize('update', $document);

        return $this->attempt(fn (): array => $this->documents->finishUpload(self::user($request), $token));
    }

    public function publish(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validate([
            'label' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:5000'],
            'release' => ['nullable', 'string', Rule::exists('document_releases', 'id')->where('document_id', DocumentService::idOf($document))],
            'files' => ['required', 'array', 'min:1', 'max:'.DocumentService::MAX_FILES],
            'files.*.token' => ['required', 'string', 'size:26'],
            'files.*.language' => ['required', 'string', fn (string $name, mixed $value, Closure $fail) => is_string($value) && FileLanguages::has($value) ? null : $fail(__('documents.errors.no_files'))],
        ]);
        $release = is_string($input['release'] ?? null) ? Release::query()->find($input['release']) : null;
        /** @var list<array{token: string, language: string}> $files */
        $files = Value::rows($input['files']);

        return $this->attempt(function () use ($document, $request, $input, $files, $release): array {
            $this->documents->publish($document, self::user($request), Value::string($input['label'] ?? ''), Value::string($input['note'] ?? ''), $files, $release);

            return $this->panel->data($document);
        });
    }

    public function describe(Request $request, Entry $document, Release $release): JsonResponse
    {
        $this->own($document, $release);
        $input = $request->validate(['label' => ['nullable', 'string', 'max:60'], 'note' => ['nullable', 'string', 'max:5000']]);
        $this->documents->describe($document, $release, Value::string($input['label'] ?? ''), Value::string($input['note'] ?? ''));

        return response()->json($this->panel->data($document));
    }

    public function makeCurrent(Request $request, Entry $document, Release $release): JsonResponse
    {
        $this->own($document, $release);
        $this->documents->makeCurrent($document, $release, self::user($request));

        return response()->json($this->panel->data($document));
    }

    public function removeRelease(Request $request, Entry $document, Release $release): JsonResponse
    {
        $this->own($document, $release);
        $this->documents->removeRelease($document, $release, self::user($request));

        return response()->json($this->panel->data($document));
    }

    public function configure(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('update', $document);
        // One address in a line, or with commas.
        $emails = array_values(array_unique(array_filter(array_map(fn (string $email): string => mb_strtolower(trim($email)), preg_split('/[\s,;]+/', $request->string('emails')->toString()) ?: []))));
        $request->merge(['emails' => $emails]);
        $input = $request->validate([
            'access' => ['required', Rule::in($this->access->kinds())],
            'emails' => ['array', 'max:500', Rule::requiredIf($request->input('access') === DocumentAccess::PEOPLE)],
            'emails.*' => ['email', 'max:190'],
            'teaser' => ['required', 'boolean'],
            'acknowledge' => ['required', 'boolean'],
            'history' => ['required', 'boolean'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['emails' => __('documents.emails'), 'emails.*' => __('documents.emails')]);
        $before = $this->documents->of($document)->access_data ?? [];
        $this->documents->configure($document, [
            'access' => $input['access'], 'access_data' => [...$before, 'emails' => $emails],
            'teaser' => $request->boolean('teaser'), 'acknowledge' => $request->boolean('acknowledge'), 'history' => $request->boolean('history'), 'valid_until' => $input['valid_until'] ?? null,
        ], self::user($request));

        return response()->json($this->panel->data($document));
    }

    /** The permanent address as a drawing for a label or a printed page. */
    public function qr(Entry $document, PublicUrls $urls): Response
    {
        Gate::authorize('update', $document);

        return QrCode::download(SiteUrl::to($urls->to('/'.DocumentPages::PATH.'/'.DocumentService::idOf($document), $document->locale)), $document->title);
    }

    private function own(Entry $document, Release $release): void
    {
        Gate::authorize('update', $document);
        abort_unless($release->document_id === DocumentService::idOf($document), 404);
    }

    /** @param Closure(): array<string, mixed> $action */
    private function attempt(Closure $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (MediaException|DocumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
