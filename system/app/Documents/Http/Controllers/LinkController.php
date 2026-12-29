<?php

declare(strict_types=1);

namespace App\Documents\Http\Controllers;

use App\Content\Models\Entry;
use App\Core\Models\User;
use App\Core\Settings\SiteTime;
use App\Documents\DocumentPanel;
use App\Documents\DocumentService;
use App\Documents\Files\FileLanguages;
use App\Documents\Links;
use App\Documents\Models\Link;
use App\Documents\Readers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The links of partners, and who confirmed having read the document. */
final readonly class LinkController
{
    public function __construct(private Links $links, private DocumentPanel $panel, private Readers $readers, private SiteTime $time) {}

    public function store(Request $request, Entry $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validate([
            'note' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'days' => ['required', 'integer', 'min:1', 'max:'.Links::MAX_DAYS],
        ], [], ['days' => __('documents.days'), 'email' => __('documents.readers.email')]);
        /** @var User $user */
        $user = $request->user();
        $this->links->make($document, $user, (string) ($input['note'] ?? ''), $input['email'] ?? null, (int) $input['days']);

        return response()->json($this->panel->data($document));
    }

    public function destroy(Request $request, Entry $document, Link $link): JsonResponse
    {
        Gate::authorize('update', $document);
        abort_unless($link->document_id === DocumentService::idOf($document), 404);
        /** @var User $user */
        $user = $request->user();
        $this->links->revoke($document, $link, $user);

        return response()->json($this->panel->data($document));
    }

    /** Everybody who confirmed, for a spreadsheet. */
    public function readers(Entry $document): StreamedResponse
    {
        Gate::authorize('update', $document);
        $rows = $this->readers->list(DocumentService::idOf($document));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{feff}");
            fputcsv($out, [__('documents.readers.name'), __('documents.readers.email'), __('documents.columns.version'), __('documents.readers.language'), __('documents.readers.when')], ';', '"', '');

            foreach ($rows as $row) {
                // A name typed by a visitor is never a formula.
                fputcsv($out, array_map(fn (string $value): string => preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value, [
                    $row->name, (string) $row->email, $row->release->version(), FileLanguages::name($row->file->language), str_replace('T', ' ', $this->time->toInput($row->created_at)),
                ]), ';', '"', '');
            }

            fclose($out);
        }, 'readers.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
