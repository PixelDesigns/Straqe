<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers\Install;

use App\Core\Http\Requests\Install\KindRequest;
use App\Core\Install\InstallSteps;
use App\Core\Install\SiteKinds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What the site will be, and with it the modules it begins with (D-157). */
class KindController
{
    public function show(Request $request, SiteKinds $kinds): Response|RedirectResponse
    {
        if ($back = InstallSteps::missingBefore($request, 'kind')) {
            return $back;
        }

        return Inertia::render('install/Kind', [
            'kinds' => $kinds->all(),
            'modules' => $kinds->modules(),
            'values' => $request->session()->get('install.kind', ['kind' => '', 'modules' => []]),
        ]);
    }

    public function store(KindRequest $request): RedirectResponse
    {
        $request->session()->put('install.kind', $request->validated());

        return redirect()->route('install.run');
    }
}
