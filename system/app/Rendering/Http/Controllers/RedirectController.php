<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Rendering\Redirects\NotFoundLog;
use App\Rendering\Redirects\Redirect;
use App\Rendering\Redirects\RedirectCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Redirects (FRONTEND.md 7.): the rules and the 404 log. */
final readonly class RedirectController
{
    public function index(): Response
    {
        return Inertia::render('site/Redirects', [
            'rules' => Redirect::query()->orderBy('source')->limit(2000)->get()->map(fn (Redirect $rule): array => [
                'id' => $rule->id,
                'source' => $rule->source.($rule->prefix ? '/*' : ''),
                'target' => $rule->target,
                'status' => $rule->status,
                'hits' => $rule->hits,
                'last_hit_at' => $rule->last_hit_at?->toIso8601String(),
            ])->values(),
            'notFound' => DB::table('not_found_log')->orderByDesc('hits')->orderByDesc('last_seen_at')->limit(200)
                ->get(['path', 'hits', 'referer', 'first_seen_at', 'last_seen_at'])
                ->map(fn (object $row): array => (array) $row)->values(),
        ]);
    }

    public function store(Request $request, ActivityLogger $log, NotFoundLog $notFound): RedirectResponse
    {
        $data = $this->validated($request, null);
        $rule = new Redirect($data);
        $rule->created_by = $this->user($request)->id;
        $rule->save();
        // It is not missing any more.
        $notFound->forget($rule->source);
        $log->log('redirect.created', meta: ['source' => $rule->source, 'target' => $rule->target]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.redirect_saved')]);

        return back();
    }

    public function update(Request $request, Redirect $redirect, ActivityLogger $log): RedirectResponse
    {
        $redirect->fill($this->validated($request, $redirect))->save();
        $log->log('redirect.updated', meta: ['source' => $redirect->source, 'target' => $redirect->target]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.redirect_saved')]);

        return back();
    }

    public function destroy(Redirect $redirect, ActivityLogger $log): RedirectResponse
    {
        $redirect->delete();
        $log->log('redirect.deleted', meta: ['source' => $redirect->source]);

        return back();
    }

    /** One address of the 404 log, or all of them. */
    public function forget(Request $request, NotFoundLog $notFound): RedirectResponse
    {
        $path = $request->string('path')->toString();
        $path === '' ? DB::table('not_found_log')->delete() : $notFound->forget($path);

        return back();
    }

    /** @return array{source: string, prefix: bool, target: string, status: int} */
    /** @return array{source: string, prefix: bool, target: string, status: int} */
    private function validated(Request $request, ?Redirect $current): array
    {
        $validator = $this->validator($request->string('source')->toString(), $request->string('target')->toString(), $request->input('status'), $current);
        $validator->validate();

        /** @var array{source: string, prefix: bool, target: string, status: int} */
        return $validator->getData()['rule'];
    }

    /**
     * The checks of one rule, cleaned up first: "/old/" → "/old", "/blog/*"
     * a prefix rule. The cleaned rule is in the data under "rule".
     */
    private function validator(string $source, string $target, mixed $status, ?Redirect $current): \Illuminate\Validation\Validator
    {
        $source = '/'.trim(trim($source), '/');
        $prefix = str_ends_with($source, '/*');
        $source = $prefix ? (rtrim(substr($source, 0, -2), '/') ?: '/') : $source;
        $target = trim($target);

        return Validator::make([
            'source' => $source,
            'target' => $target,
            'status' => $status,
            'rule' => ['source' => $source, 'prefix' => $prefix, 'target' => $target, 'status' => Value::int($status)],
        ], [
            'source' => ['required', 'string', 'max:512', 'regex:#^/[^\s?\#]*$#', Rule::unique('redirects', 'source')->ignore($current?->id), Rule::notIn(['/'])],
            'target' => ['required', 'string', 'max:1000', 'regex:#^(/[^\s]*|https?://\S+)$#', 'different:source'],
            'status' => ['required', Rule::in([301, 302, '301', '302'])],
        ], attributes: ['source' => __('public.redirect_source'), 'target' => __('public.redirect_target'), 'status' => __('public.redirect_status')]);
    }

    /**
     * Rules from a CSV file (M13.1): each row checked like one typed in; the
     * good ones are saved, the rest are listed with their line.
     */
    public function import(Request $request, ActivityLogger $log, NotFoundLog $notFound): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024', 'mimetypes:text/plain,text/csv,application/csv,text/x-csv']], attributes: ['file' => __('public.redirect_file')]);
        $file = $request->file('file');
        $rows = $file instanceof UploadedFile ? RedirectCsv::rows((string) file_get_contents($file->getRealPath())) : null;

        if ($rows === null) {
            throw ValidationException::withMessages(['file' => __('public.redirect_file_text')]);
        }

        if (count($rows) > RedirectCsv::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('public.redirect_file_rows', ['max' => RedirectCsv::MAX_ROWS])]);
        }

        $user = $this->user($request);
        $created = 0;
        $problems = [];

        foreach ($rows as $row) {
            $validator = $this->validator($row['source'], $row['target'], $row['status'], null);

            if ($validator->fails()) {
                $problems[] = __('public.redirect_import_line', ['line' => $row['line'], 'message' => $validator->errors()->first()]);

                continue;
            }

            /** @var array{source: string, prefix: bool, target: string, status: int} $data */
            $data = $validator->getData()['rule'];
            $rule = new Redirect($data);
            $rule->created_by = $user->id;
            $rule->save();
            $notFound->forget($rule->source);
            $created++;
        }

        $log->log('redirect.imported', meta: ['created' => $created, 'skipped' => count($problems)]);
        Inertia::flash('toast', ['type' => $problems === [] ? 'success' : 'info', 'message' => __('public.redirect_imported', ['created' => $created, 'skipped' => count($problems)])]);
        Inertia::flash('redirectImport', array_slice($problems, 0, 50));

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
