<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Views\ModulePage;
use App\Core\Http\ClientIp;
use App\Documents\CurrentFiles;
use App\Documents\DocumentAccess;
use App\Documents\DocumentExtensions;
use App\Documents\Files\DocumentStorage;
use App\Documents\Files\ZipStream;
use App\Documents\Models\Document;
use App\Documents\Models\DocumentFile;
use App\Documents\Stats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The addresses of the files. "/dokumentum/{id}" never changes: it always
 * gives the current file, "/{id}/de" the one in a language, "/{id}/de/nezet"
 * opens it in the browser. "/fajl/{id}" is one file of a release for good.
 */
final readonly class DocumentPages
{
    public const string PATH = 'dokumentum';

    public const string VIEW = 'nezet';

    public const string FILE = 'fajl';

    public const string ZIP = 'csomag';

    public const string LIST = 'lista';

    public const string CONFIRM = 'igazolas';

    public const string LINK = 'link';

    private const int ZIP_FILES = 100;

    private const int ZIP_BYTES = 250 * 1024 * 1024;

    private const string ID = '[0-9a-z]{26}';

    public function __construct(private DocumentAccess $access, private DocumentStorage $storage, private Stats $stats, private Shelf $shelf, private DocumentMarkup $markup, private Locales $locales, private ReaderPages $readers, private DocumentExtensions $more) {}

    public function show(Request $request, string $rest): ModulePage|Response|null
    {
        $id = self::ID;

        return match (true) {
            preg_match("~^({$id})(?:/([a-z]{2,3}))?(/".self::VIEW.')?$~', $rest, $match) === 1 => $this->current($request, $match[1], $match[2] ?? '', isset($match[3])),
            preg_match('~^'.self::FILE."/({$id})$~", $rest, $match) === 1 => $this->file($request, $match[1]),
            preg_match('~^'.self::LIST.'/([a-z0-9-]{3,40})$~', $rest, $match) === 1 => $this->more($request, $match[1]),
            preg_match('~^'.self::LINK.'/([0-9a-z-]{67})(?:/([a-z]{2,3}(?:/'.self::VIEW.')?))?$~', $rest, $match) === 1 => $this->readers->link($request, $match[1], $match[2] ?? '', $this),
            preg_match('~^'.self::CONFIRM."/({$id})$~", $rest, $match) === 1 => $this->readers->confirmation($request, $match[1], $this->locales->current()),
            $rest === self::ZIP => $this->zip($request),
            default => $this->more->page($request, $rest),
        };
    }

    private function current(Request $request, string $id, string $language, bool $view): ?Response
    {
        $document = $this->allowed($id, $request);

        if ($document === null) {
            return null;
        }

        $files = CurrentFiles::of($document->releases()->with('files')->get(), $document->current_release_id);
        $file = $language === '' ? $files->best($this->locales->current()) : ($files->files[$language]['file'] ?? null);

        return $file === null || ($view && ! $file->isViewable()) ? null : $this->send($file, $request, $view);
    }

    /** One of an earlier release: only while the document shows them, or it is what it serves now. */
    private function file(Request $request, string $id): ?Response
    {
        $file = DocumentFile::query()->find($id);
        $document = $file === null ? null : $this->allowed($file->document_id, $request);

        if ($file === null || $document === null) {
            return null;
        }

        $current = CurrentFiles::of($document->releases()->with('files')->get(), $document->current_release_id);
        $release = $document->releases()->find($file->release_id);
        // One newer than the current was taken back, or is not out yet.
        $isPast = $current->release !== null && $release !== null && $release->seq <= $current->release->seq;
        $isCurrent = array_any($current->files, fn (array $one): bool => $one['file']->id === $file->id);

        return $isCurrent || ($isPast && $document->history) || $this->access->isEditor($request) ? $this->send($file, $request, false) : null;
    }

    /** Those of a list that this visitor may open, and everybody may not. */
    private function more(Request $request, string $scope): Response
    {
        $entries = array_values(array_filter($this->shelf->listed($scope, $request), fn (Entry $entry): bool => $this->shelf->of($entry)->document->access !== DocumentAccess::ALL));

        return new Response($entries === [] ? '' : $this->markup->lines($this->shelf->notes($scope), ...$entries), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** The ticked ones together, each in the language of the page. */
    private function zip(Request $request): ?Response
    {
        $ids = array_slice(array_values(array_unique(array_filter(explode(',', $request->string('d')->toString()), fn (string $id): bool => preg_match('/^'.self::ID.'$/', $id) === 1))), 0, self::ZIP_FILES);

        // Reading hundreds of megabytes is not for a loop.
        if ($ids === [] || ! RateLimiter::attempt('documents-zip:'.ClientIp::key($request), 20, fn (): true => true, 600)) {
            return $ids === [] ? null : new Response((string) __('documents_public.busy'), 429, ['Content-Type' => 'text/plain; charset=UTF-8', 'Retry-After' => '600']);
        }

        $zip = new ZipStream;
        $bytes = 0;

        foreach ($ids as $id) {
            $document = $this->allowed($id, $request);
            $file = $document === null ? null : CurrentFiles::of($document->releases()->with('files')->get(), $document->current_release_id)->best($this->locales->current());
            $path = $file === null ? null : $this->storage->path($file);

            // One that is gone or closed is left out; past the limit the rest is.
            if ($file !== null && $path !== null && $bytes + $file->size <= self::ZIP_BYTES) {
                $zip->add($path, $file->name, $file->size, $file->crc, $file->created_at);
                $bytes += $file->size;
                $this->stats->hit($id, Stats::DOWNLOAD, $request);
            }
        }

        if ($bytes === 0) {
            return null;
        }

        return new StreamedResponse(function () use ($zip): void {
            $out = fopen('php://output', 'wb');

            if ($out !== false) {
                $zip->send($out);
                fclose($out);
            }
        }, 200, ['Content-Type' => 'application/zip', 'Content-Length' => (string) $zip->length(), 'Content-Disposition' => 'attachment; filename="'.((string) __('documents_public.zip_name')).'.zip"', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The document when it is out and the visitor may open it. */
    private function allowed(string $id, Request $request): ?Document
    {
        $document = Document::query()->find($id);

        if ($document === null || (DocumentAccess::page($id, $this->locales->current()) === null && ! $this->access->isEditor($request))) {
            return null;
        }

        return $this->access->admits($document, $request) ? $document : null;
    }

    public function send(DocumentFile $file, Request $request, bool $view): ?Response
    {
        $path = $this->storage->path($file);

        if ($path === null) {
            return null;
        }

        $this->stats->hit($file->document_id, $view ? Stats::VIEW : Stats::DOWNLOAD, $request);
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => DocumentStorage::mime($file), 'X-Content-Type-Options' => 'nosniff'], false);
        $response->setContentDisposition($view ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file->name, preg_replace('/[^A-Za-z0-9._ -]+/', '-', Str::ascii($file->name)) ?: 'document');

        return $response;
    }
}
