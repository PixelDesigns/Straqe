<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Install\Installation;
use App\Core\Models\ActivityLogEntry;
use App\Core\Settings\Settings;
use App\Core\System\Cron;
use App\Core\System\SystemHealth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Access is checked by the "can" middleware of the routes. */
class SystemController
{
    public function health(SystemHealth $health, Cron $cron): Response
    {
        return Inertia::render('system/Health', [
            'checks' => $health->checks(),
            'cronIsLate' => $cron->isLate(),
            'cronCommand' => $cron->command(),
            'version' => Installation::version(),
        ]);
    }

    public function log(Request $request): Response
    {
        $action = $request->string('action')->limit(64, '')->toString();

        $entries = $this->entries($action)
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (ActivityLogEntry $entry): array => [
                'id' => $entry->id,
                'action' => $this->label($entry->action),
                'user' => $entry->user?->name,
                'details' => $this->details($entry),
                'ip' => $entry->ip,
                'created_at' => $entry->created_at?->toIso8601String(),
            ]);

        return Inertia::render('system/Log', [
            'entries' => $entries,
            'action' => $action,
            'actions' => ActivityLogEntry::query()->distinct()->orderBy('action')->pluck('action')
                ->map(fn (string $key): array => ['key' => $key, 'label' => $this->label($key)]),
        ]);
    }

    /** Every entry of the filter, not only the page seen (D-182). */
    public function exportLog(Request $request, ActivityLogger $log, Settings $settings): StreamedResponse
    {
        $action = $request->string('action')->limit(64, '')->toString();
        $timezone = $settings->string('site.timezone');
        $log->log('log.exported', null, [], $request->user());

        return response()->streamDownload(function () use ($action, $timezone): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // Excel only takes it for UTF-8 with this.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, array_map(fn (string $column): string => __("activity.columns.{$column}"), ['time', 'action', 'user', 'details', 'ip']), ';', '"', '');

            foreach ($this->entries($action)->lazyByIdDesc(500) as $entry) {
                fputcsv($out, array_map(
                    // A value starting with = + - @ would run as a formula in Excel.
                    fn (string $value): string => preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value,
                    [(string) $entry->created_at?->timezone($timezone)->format('Y-m-d H:i:s'), $this->label($entry->action), (string) $entry->user?->name, $this->details($entry), (string) $entry->ip],
                ), ';', '"', '');
            }

            fclose($out);
        }, 'straqe-log-'.now($timezone)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<ActivityLogEntry> */
    private function entries(string $action): Builder
    {
        return ActivityLogEntry::query()->with('user:id,name')->when($action !== '', fn (Builder $query) => $query->where('action', $action));
    }

    private function label(string $action): string
    {
        $key = "activity.actions.{$action}";

        return trans()->has($key) ? __($key) : $action;
    }

    private function details(ActivityLogEntry $entry): string
    {
        $parts = [];

        foreach (['name', 'type', 'email', 'role'] as $key) {
            if (is_string($entry->meta[$key] ?? null) && $entry->meta[$key] !== '') {
                $parts[] = $entry->meta[$key];
            }
        }

        if (is_string($entry->meta['from'] ?? null) && is_string($entry->meta['to'] ?? null)) {
            $parts[] = "{$entry->meta['from']} → {$entry->meta['to']}";
        }

        if (is_string($entry->meta['section'] ?? null)) {
            $parts[] = __("activity.sections.{$entry->meta['section']}");
        }

        return implode(' · ', $parts);
    }
}
