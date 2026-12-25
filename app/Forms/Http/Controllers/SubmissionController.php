<?php

declare(strict_types=1);

namespace App\Forms\Http\Controllers;

use App\Core\Leads\LeadSources;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Payments\Payments;
use App\Forms\FormPayments;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;
use App\Forms\Models\SubmissionFile;
use App\Forms\SubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The sends of a form (MENUS-FORMS.md 5.). Access: forms.submissions. */
final readonly class SubmissionController
{
    public function __construct(private SubmissionService $submissions) {}

    public function index(Request $request, Form $form): Response
    {
        $filter = in_array($request->query('filter'), ['unread', 'starred'], true) ? (string) $request->query('filter') : 'all';
        $search = mb_substr(trim($request->string('q')->toString()), 0, 100);
        // The sends of the form in every language: one list (MULTILINGUAL.md 5.).
        $query = Submission::query()->whereIn('form_id', self::group($form))->withCount('files')
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($filter === 'starred', fn ($query) => $query->where('starred', true))
            ->when($search !== '', fn ($query) => $query->where('search', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->latest('created_at');
        $page = $query->paginate(50)->withQueryString();

        return Inertia::render('forms/Submissions', [
            'form' => ['id' => $form->id, 'name' => $form->name, 'columns' => $this->columns($form)],
            'submissions' => [
                'data' => collect($page->items())->map(fn (Submission $submission): array => [
                    'id' => $submission->id,
                    'created_at' => $submission->created_at->toIso8601String(),
                    'read' => $submission->read_at !== null,
                    'starred' => $submission->starred,
                    'files' => (int) $submission->getAttribute('files_count'),
                    'locale' => $submission->locale,
                    'payment' => $submission->pay_status === null ? null : ['status' => $submission->pay_status, 'amount' => Price::format((int) $submission->pay_amount, (string) $submission->pay_currency)],
                    'values' => collect($submission->data)->mapWithKeys(fn (array $answer): array => [$answer['key'] => is_array($answer['value']) ? implode(', ', $answer['value']) : $answer['value']])->all(),
                ])->all(),
                'links' => ['prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
            'filters' => ['filter' => $filter, 'q' => $search],
            'unread' => Submission::query()->whereIn('form_id', self::group($form))->whereNull('read_at')->count(),
            'multilingual' => Form::query()->where('translation_group', $form->translation_group)->count() > 1,
            'canManage' => $this->user($request)->hasCapability('forms.manage'),
        ]);
    }

    public function show(Submission $submission): Response
    {
        if ($submission->read_at === null) {
            $submission->forceFill(['read_at' => now()])->save();
        }

        $submission->load(['form', 'files']);

        return Inertia::render('forms/Submission', [
            'form' => ['id' => $submission->form->id, 'name' => $submission->form->name],
            'submission' => [
                'id' => $submission->id,
                'created_at' => $submission->created_at->toIso8601String(),
                'page' => $submission->page,
                'starred' => $submission->starred,
                'newsletter' => $submission->newsletter,
                'pay_status' => $submission->pay_status,
                'pay_currency' => $submission->pay_currency,
                'payments' => $submission->pay_status === null ? [] : app(Payments::class)->listed(FormPayments::TYPE, $submission->id),
                'answers' => $submission->data,
                // Where the visitor came from (D-123).
                'lead' => app(LeadSources::class)->of('form', $submission->id),
                'files' => $submission->files->map(fn (SubmissionFile $file): array => [
                    'id' => $file->id, 'field' => $file->field, 'name' => $file->name, 'size' => $file->size,
                    'url' => route('forms.files.show', $file->id, false),
                ])->all(),
            ],
        ]);
    }

    public function update(Request $request, Submission $submission): RedirectResponse
    {
        $request->validate(['starred' => ['sometimes', 'boolean'], 'read' => ['sometimes', 'boolean']]);
        if ($request->has('starred')) {
            $submission->starred = $request->boolean('starred');
        }

        if ($request->has('read')) {
            $submission->read_at = $request->boolean('read') ? now()->toImmutable() : null;
        }

        $submission->save();

        return back();
    }

    public function destroy(Request $request, Form $form): RedirectResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string']]);
        $count = $this->submissions->delete($form, array_values(array_map(strval(...), (array) $request->input('ids'))), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('forms.submissions_deleted', $count, ['count' => $count])]);

        return to_route('forms.submissions.index', $form->id);
    }

    /** Every send of the form, for Excel: UTF-8 with BOM, semicolons. */
    public function export(Form $form): StreamedResponse
    {
        $columns = $this->columns($form);
        $name = 'bekuldesek-'.str($form->name)->slug()->limit(40, '').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($form, $columns): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            $isPaid = Submission::query()->whereIn('form_id', self::group($form))->whereNotNull('pay_status')->exists();
            fputcsv($out, [__('forms.export.date'), __('forms.export.page'), ...array_column($columns, 'label'), ...($isPaid ? [__('payments.title'), __('forms.export.amount'), __('forms.export.currency')] : [])], ';', '"', '');

            Submission::query()->whereIn('form_id', self::group($form))->orderBy('created_at')->lazyById(200)->each(function (Submission $submission) use ($out, $columns, $isPaid): void {
                $values = collect($submission->data)->mapWithKeys(fn (array $answer): array => [$answer['key'] => is_array($answer['value']) ? implode(', ', $answer['value']) : $answer['value']]);
                // A value starting with = + - @ would run as a formula in Excel.
                $cells = array_map(fn (string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell,
                    array_map(fn (array $column): string => (string) ($values[$column['key']] ?? ''), $columns));
                fputcsv($out, [$submission->created_at->format('Y-m-d H:i'), (string) $submission->page, ...$cells, ...($isPaid ? [$submission->pay_status === null ? '' : __("payments.statuses.{$submission->pay_status}"), $submission->pay_amount === null ? '' : Price::decimal($submission->pay_amount), (string) $submission->pay_currency] : [])], ';', '"', '');
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A sent file, only to someone signed in with the right (D-083). */
    public function file(SubmissionFile $file): StreamedResponse
    {
        return Storage::disk('local')->download($file->path, $file->name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /**
     * The columns of the list and the export: the form's fields now, then
     * fields only older sends have.
     *
     * @return list<array{key: string, label: string}>
     */
    private function columns(Form $form): array
    {
        $columns = [];

        foreach ($form->fields as $field) {
            if ($field['type'] !== 'content') {
                $columns[(string) $field['key']] = ['key' => (string) $field['key'], 'label' => (string) ($field['label'] ?: $field['key'])];
            }
        }

        return array_values($columns);
    }

    /** @return list<string> the form and its translations */
    public static function group(Form $form): array
    {
        return array_values(array_map(strval(...), Form::query()->where('translation_group', $form->translation_group)->pluck('id')->all()));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
