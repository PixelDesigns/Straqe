<?php

declare(strict_types=1);

namespace App\Api\Http;

use App\Api\ApiKey;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → API: the keys of the public API. A new key is shown once. */
final readonly class ApiKeyController
{
    public function index(): Response
    {
        return Inertia::render('site/Api', [
            'keys' => ApiKey::query()->latest('created_at')->get()->map(fn (ApiKey $key): array => [
                'id' => $key->id,
                'name' => $key->name,
                'prefix' => $key->prefix,
                'created_at' => $key->created_at->toIso8601String(),
                'last_used_at' => $key->last_used_at?->toIso8601String(),
            ]),
            'base' => SiteUrl::to('api/v1'),
        ]);
    }

    public function store(Request $request, ActivityLogger $log): RedirectResponse
    {
        /** @var array{name: string} $valid */
        $valid = $request->validate(['name' => ['required', 'string', 'max:100']]);
        [$key, $secret] = ApiKey::issue(trim($valid['name']), $request->user()?->id);
        $log->log('api.key_created', $key, ['name' => $key->name]);
        // Only this once: afterwards only its hash is known.
        Inertia::flash('apiKey', $secret);

        return back();
    }

    public function destroy(ApiKey $key, ActivityLogger $log): RedirectResponse
    {
        $key->delete();
        $log->log('api.key_revoked', null, ['name' => $key->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('api.revoked')]);

        return back();
    }
}
