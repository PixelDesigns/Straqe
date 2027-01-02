<?php

declare(strict_types=1);

namespace App\Builder\Http\Controllers;

use App\Builder\Dark\DarkMode;
use App\Builder\Design\DesignSystem;
use App\Builder\Design\StyleClasses;
use App\Builder\Elements\ServedElements;
use App\Builder\Models\StyleClass;
use App\Core\Activity\ActivityLogger;
use App\Core\System\Value;
use App\Media\Library\MediaPresenter;
use App\Media\Library\MediaService;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Uploads\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The Design page: colors, variables, fonts, base styles, classes. Developers only (route). */
class DesignController
{
    public function __construct(
        private readonly DesignSystem $design,
        private readonly StyleClasses $classes,
        private readonly ActivityLogger $log,
    ) {}

    public function show(Request $request, MediaPresenter $presenter, MediaService $media, ServedElements $served): Response
    {
        $usage = $this->classes->usage();

        return Inertia::render('design/Index', [
            'design' => $this->design->get(),
            'darkMode' => app(DarkMode::class)->isOn(),
            'unserved' => $served->missing(),
            'classes' => array_map(fn (array $class): array => [...$class, 'usage' => $usage[$class['id']] ?? 0], $this->classes->all()),
            'fonts' => Media::query()->where('kind', MediaKind::Font)->orderBy('filename')->get()
                ->map(fn (Media $media): array => ['id' => $media->id, 'name' => $media->filename, 'url' => $presenter->url($media)])
                ->values(),
            'fontMedia' => (object) $this->design->fontMedia(),
            // Font files can be uploaded right here, into the media library.
            'upload' => [
                'allowed' => $request->user()?->can('media.upload') === true ? ['woff2'] : [],
                'max_bytes' => $media->maxBytes(),
                'chunk_bytes' => ChunkedUpload::CHUNK_BYTES,
                'can' => ['upload' => $request->user()?->can('media.upload') === true, 'edit' => false, 'delete' => false],
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->design->save((array) $request->input('design'));
        $this->log->log('settings.updated', meta: ['section' => 'design']);

        return $this->done('builder.design.saved');
    }

    /** Many classes at once (D-186): the ones that exist change only when it was asked for. */
    public function storeClasses(Request $request): RedirectResponse
    {
        $request->validate(['classes' => ['required', 'array', 'list', 'max:500'], 'classes.*' => ['array'], 'overwrite' => ['boolean']]);
        $existing = StyleClass::query()->pluck('id', 'name')->all();
        $classes = [];

        foreach ($request->array('classes') as $class) {
            $class = Value::array($class);
            $name = trim(Value::string($class['name'] ?? null));

            if (! isset($existing[$name]) || $request->boolean('overwrite')) {
                $classes[] = ['id' => $existing[$name] ?? strtolower((string) Str::ulid()), 'name' => $name, 'style' => $class['style'] ?? [], 'css' => $class['css'] ?? null];
            }
        }

        $this->classes->save($classes);
        $this->log->log('settings.updated', meta: ['section' => 'design']);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('builder.design.classes_added', count($classes), ['count' => count($classes)])]);

        return back();
    }

    public function updateClass(Request $request, StyleClass $class): RedirectResponse
    {
        $this->classes->save([[...$class->toBuilder(), 'style' => $class->style, 'name' => $request->string('name')->trim()->toString()]]);

        return $this->done('builder.design.class_saved');
    }

    public function destroyClass(StyleClass $class): RedirectResponse
    {
        $this->classes->delete($class);

        return $this->done('builder.design.class_deleted');
    }

    /** One file with everything, to start the next site from. */
    public function export(): StreamedResponse
    {
        $data = [
            'cms' => 'design',
            'version' => 1,
            'design' => $this->design->get(),
            'classes' => array_map(fn (array $class): array => ['name' => $class['name'], 'style' => $class['style'], 'css' => $class['css']], $this->classes->all()),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'design.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /**
     * Replaces the design and adds or updates the classes by name. Font files
     * are not in the file: fonts of another site lose their files here.
     */
    public function import(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048']]);
        $file = $request->file('file');
        $data = json_decode($file instanceof UploadedFile ? (string) $file->get() : '', true);

        if (! is_array($data) || ($data['cms'] ?? null) !== 'design' || ! is_array($data['design'] ?? null)) {
            throw ValidationException::withMessages(['file' => __('builder.design.bad_import')]);
        }

        DB::transaction(function () use ($data): void {
            $this->design->save($data['design']);
            $existing = StyleClass::query()->pluck('id', 'name')->all();
            $classes = array_map(fn (array $class): array => [
                ...$class,
                'id' => $existing[Value::string($class['name'] ?? '')] ?? strtolower((string) Str::ulid()),
            ], array_values(array_filter(is_array($data['classes'] ?? null) ? $data['classes'] : [], is_array(...))));
            $this->classes->save($classes);
        });
        $this->log->log('settings.updated', meta: ['section' => 'design']);

        return $this->done('builder.design.imported');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return back();
    }
}
