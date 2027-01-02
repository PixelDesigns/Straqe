<?php

declare(strict_types=1);

namespace App\Documents\Http\Controllers;

use App\Content\Entries\EntryInput;
use App\Content\Entries\EntryService;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Documents\DocumentException;
use App\Documents\DocumentExtensions;
use App\Documents\DocumentService;
use App\Documents\Files\FileLanguages;
use App\Media\MediaException;
use App\Media\Uploads\ChunkedUpload;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Many files at once: each becomes a new document, a new release of one that
 * is there, or a language of either, as their names say. The browser sends
 * the documents one after the other, so no request is long.
 */
final readonly class BulkController
{
    private const int NAMES = 200;

    public function __construct(private DocumentService $documents, private DocumentExtensions $more, private EntryService $entries, private SchemaRepository $schema, private Locales $locales) {}

    public function show(): Response
    {
        return Inertia::render('documents/Bulk', [
            'languages' => FileLanguages::options($this->locales->all()),
            'upload' => ['allowed' => $this->documents->extensions(), 'max_bytes' => $this->documents->maxBytes(), 'chunk_bytes' => ChunkedUpload::CHUNK_BYTES],
            'categories' => $this->terms('document_category'),
            'types' => $this->terms('document_type'),
            'mayPublish' => Gate::allows('entries.document.publish'),
        ]);
    }

    public function startUpload(Request $request): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:0']]);

        return self::attempt(fn (): array => ['token' => $this->documents->startUpload(self::user($request), Value::string($input['name']), Value::int($input['size']))]);
    }

    public function chunk(Request $request, string $token): JsonResponse
    {
        $offset = $request->query('offset');

        if (! is_string($offset) || ! ctype_digit($offset) || strlen($request->getContent()) > ChunkedUpload::CHUNK_BYTES) {
            return response()->json(['message' => __('media.errors.upload_broken')], 422);
        }

        return self::attempt(fn (): array => ['received' => $this->documents->receive(self::user($request), $token, (int) $offset, $request->getContent())]);
    }

    public function finishUpload(Request $request, string $token): JsonResponse
    {
        return self::attempt(fn (): array => $this->documents->finishUpload(self::user($request), $token));
    }

    /** What there is already for these names: a document with the same title, a product with its code in the name. */
    public function match(Request $request): JsonResponse
    {
        $input = $request->validate(['items' => ['required', 'array', 'max:'.self::NAMES], 'items.*.title' => ['required', 'string', 'max:255'], 'items.*.name' => ['required', 'string', 'max:255']]);
        /** @var list<array{title: string, name: string}> $items */
        $items = Value::rows($input['items']);
        $wanted = array_flip(array_map(fn (array $item): string => self::flat($item['title']), $items));
        $user = self::user($request);
        $known = [];

        foreach (Entry::query()->where('type', DocumentService::TYPE)->whereNot('status', EntryStatus::Trash)->select(['id', 'type', 'title', 'status', 'author_id', 'locale', 'translation_group'])->lazyById(500) as $entry) {
            $flat = self::flat($entry->title);

            if (isset($wanted[$flat]) && ! isset($known[$flat]) && $user->can('update', $entry)) {
                $known[$flat] = ['id' => $entry->id, 'title' => $entry->title];
            }
        }

        return response()->json(['items' => array_map(fn (array $item): array => ['document' => $known[self::flat($item['title'])] ?? null, 'product' => $this->more->product($item['name'])], $items)]);
    }

    /** One document of the many. */
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'document' => ['nullable', 'string', 'size:26'],
            'title' => ['required_without:document', 'nullable', 'string', 'max:255'],
            'label' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', Rule::in(array_column($this->terms('document_category'), 'id'))],
            'type' => ['nullable', Rule::in(array_column($this->terms('document_type'), 'id'))],
            'product' => ['nullable', 'string', 'size:26'],
            'publish' => ['boolean'],
            'files' => ['required', 'array', 'min:1', 'max:'.DocumentService::MAX_FILES],
            'files.*.token' => ['required', 'string', 'size:26'],
            'files.*.language' => ['required', 'string', fn (string $name, mixed $value, Closure $fail) => is_string($value) && FileLanguages::has($value) ? null : $fail(__('documents.errors.no_files'))],
        ]);
        $user = self::user($request);
        /** @var list<array{token: string, language: string}> $files */
        $files = Value::rows($input['files']);
        $existing = is_string($input['document'] ?? null) ? Entry::query()->where('type', DocumentService::TYPE)->findOrFail($input['document']) : null;
        $existing === null ?: Gate::authorize('update', $existing);
        $request->boolean('publish') && $existing === null ? Gate::authorize('entries.document.publish') : null;

        return self::attempt(function () use ($existing, $input, $user, $files, $request): array {
            $entry = $existing ?? $this->start(Value::string($input['title']), Value::text($input['category'] ?? null), Value::text($input['type'] ?? null), $user);

            try {
                $this->documents->publish($entry, $user, Value::string($input['label'] ?? ''), '', $files);
            } catch (\Throwable $error) {
                // A page without its file is only in the way.
                $existing !== null ?: $this->entries->delete($entry, null);

                throw $error;
            }

            if ($existing === null && $request->boolean('publish')) {
                $this->entries->setStatus($entry, EntryStatus::Published, $user);
            }

            if (is_string($input['product'] ?? null)) {
                $this->more->tie(DocumentService::idOf($entry), $input['product']);
            }

            return ['id' => $entry->id, 'url' => route('content.edit', [DocumentService::TYPE, $entry->id], false)];
        });
    }

    private function start(string $title, ?string $category, ?string $type, User $user): Entry
    {
        $definition = $this->schema->get()->type(DocumentService::TYPE) ?? abort(404);
        $entry = $this->entries->create($definition, trim($title), $user, locale: $this->locales->default());
        $terms = array_filter(['document_category' => $category, 'document_type' => $type]);

        if ($terms !== []) {
            $this->entries->update($entry, new EntryInput($entry->title, $entry->slug, $entry->fields, array_map(fn (string $id): array => [$id], $terms)), $user);
        }

        return $entry;
    }

    /** @return list<array{id: string, name: string}> */
    private function terms(string $taxonomy): array
    {
        return array_values(Term::query()->where('taxonomy', $taxonomy)->where('locale', $this->locales->default())->orderBy('name')->get()->map(fn (Term $term): array => ['id' => $term->id, 'name' => $term->name])->all());
    }

    private static function flat(string $title): string
    {
        return Str::slug(Str::ascii($title));
    }

    /** @param Closure(): array<string, mixed> $action */
    private static function attempt(Closure $action): JsonResponse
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
