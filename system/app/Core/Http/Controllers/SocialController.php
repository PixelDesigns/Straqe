<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Core\Social\SocialNetworks;
use App\Core\Social\SocialProfiles;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Social profiles: the addresses the social icons and schema.org use. */
final readonly class SocialController
{
    public function show(SocialProfiles $profiles): Response
    {
        return Inertia::render('site/Social', [
            'profiles' => $profiles->all(),
            'networks' => array_map(fn (string $key, array $network): array => ['key' => $key, 'label' => $network['label']], array_keys(SocialNetworks::NETWORKS), SocialNetworks::NETWORKS),
        ]);
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'profiles' => ['present', 'array', 'max:20'],
            'profiles.*.network' => ['required', 'string', Rule::in(array_keys(SocialNetworks::NETWORKS))],
            'profiles.*.url' => ['required', 'string', 'max:500', 'url:https'],
        ]);

        /** @var list<array{network: string, url: string}> $profiles */
        $profiles = array_map(fn (array $profile): array => ['network' => Value::string($profile['network']), 'url' => trim(Value::string($profile['url']))], Value::rows($request->input('profiles')));
        $settings->set(['social.profiles' => $profiles]);
        $log->log('settings.updated', meta: ['section' => 'social']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
