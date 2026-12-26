<?php

declare(strict_types=1);

namespace App\Core\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse
    {
        // The password was typed a moment ago, so do not ask for it again when
        // the user is sent straight to the two-factor setup.
        $request->session()->passwordConfirmed();

        return redirect()->intended(Fortify::redirects('login'));
    }
}
