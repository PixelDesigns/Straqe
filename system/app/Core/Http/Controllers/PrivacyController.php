<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Settings → Privacy (M10.4): a person's data by e-mail address, its export
 * and erasure, and how long each source keeps its items. The e-mail address
 * always travels in the body of a POST, never in an address, and it is not
 * written in the activity log.
 */
final readonly class PrivacyController
{
    public function __construct(private PersonalData $data) {}

    public function show(): Response
    {
        return Inertia::render('site/Privacy', [
            'sources' => collect($this->data->sources())->map(fn ($source, string $key): array => [
                'key' => $key,
                'label' => $source->label(),
                'retention' => $this->data->retention($key),
            ])->values(),
            'months' => PersonalData::RETENTION_MONTHS,
            // For the privacy notice: what the site keeps in a browser and who gets data, as it is set up now.
            'disclosures' => app(Disclosures::class)->all(),
        ]);
    }

    public function find(Request $request): JsonResponse
    {
        $email = $this->email($request);

        return response()->json(['sources' => collect($this->data->find($email))->map(fn (array $source, string $key): array => [
            'key' => $key,
            'label' => $source['label'],
            'items' => array_map(fn (array $item): array => [...$item, 'files' => array_column($item['files'], 'name')], $source['items']),
        ])->values()]);
    }

    public function export(Request $request, ActivityLogger $log): BinaryFileResponse
    {
        $path = $this->data->export($this->email($request));
        $log->log('privacy.exported');

        return response()->download($path, 'szemelyes-adatok.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function erase(Request $request, ActivityLogger $log): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);
        $deleted = $this->data->erase($this->email($request));
        $log->log('privacy.erased', meta: ['count' => array_sum($deleted)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.privacy.erased', ['count' => array_sum($deleted)])]);

        return back();
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $keys = array_keys($this->data->sources());
        $request->validate([
            'retention' => ['present', 'array'],
            'retention.*' => ['integer', Rule::in(PersonalData::RETENTION_MONTHS)],
        ]);
        $values = [];

        foreach ($keys as $key) {
            $values["privacy.retention.{$key}"] = Value::int($request->input("retention.{$key}", 0));
        }

        $settings->set($values);
        $log->log('settings.updated', meta: ['section' => 'privacy']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    private function email(Request $request): string
    {
        /** @var array{email: string} $valid */
        $valid = $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);

        return $valid['email'];
    }
}
