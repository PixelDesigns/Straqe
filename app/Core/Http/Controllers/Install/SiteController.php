<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\SiteRequest;
use App\Core\Settings\SiteOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteController
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('install.database')) {
            return redirect()->route('install.database');
        }

        return Inertia::render('install/Site', [
            'values' => $request->session()->get('install.site', [
                'name' => '',
                'locale' => app()->getLocale(),
                // Empty: the browser's (Site.vue).
                'timezone' => app()->getLocale() === 'hu' ? 'Europe/Budapest' : '',
                'admin_path' => 'admin',
            ]),
            'locales' => SiteOptions::locales(),
            'timezones' => SiteOptions::timezones(),
        ]);
    }

    public function store(SiteRequest $request): RedirectResponse
    {
        $request->session()->put('install.site', $request->validated());

        return redirect()->route('install.account');
    }
}
