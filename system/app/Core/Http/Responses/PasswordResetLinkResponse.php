<?php

declare(strict_types=1);

namespace App\Core\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Answers a failed reset link request exactly like a successful one, so the
 * form does not reveal which e-mail addresses have an account.
 */
class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request): RedirectResponse
    {
        return back()->with('status', __('passwords.sent'));
    }
}
