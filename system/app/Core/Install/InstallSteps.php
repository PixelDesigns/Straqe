<?php

declare(strict_types=1);

namespace App\Core\Install;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The questions of the installer in their order. The answers wait in the
 * session until the last one is there (the look is only the browser's matter,
 * so it is not among them).
 */
final class InstallSteps
{
    private const array ORDER = ['database', 'account', 'profile', 'site', 'kind'];

    /** Back to the first question before this step that has no answer yet. */
    public static function missingBefore(Request $request, string $step): ?RedirectResponse
    {
        foreach (self::ORDER as $earlier) {
            if ($earlier === $step) {
                return null;
            }

            if (! $request->session()->has("install.{$earlier}")) {
                return redirect()->route("install.{$earlier}");
            }
        }

        return null;
    }
}
