<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Http\Requests\AcceptInvitationRequest;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Users\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Reached through the signed link of the invitation e-mail. */
class InvitationController
{
    public function show(User $user): Response|RedirectResponse
    {
        if (! $this->isOpen($user)) {
            return redirect()->route('login')->with('status', __('core.invitation_used'));
        }

        return Inertia::render('auth/AcceptInvitation', [
            'name' => $user->name,
            'email' => $user->email,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // The signature covers the whole URL, so the form posts back to it.
            'action' => request()->fullUrl(),
        ]);
    }

    private function isOpen(User $user): bool
    {
        return $user->status === UserStatus::Invited && hash_equals(UserService::addressMark($user), (string) request()->query('for', ''));
    }

    public function store(AcceptInvitationRequest $request, User $user, UserService $users): RedirectResponse
    {
        if (! $this->isOpen($user)) {
            return redirect()->route('login')->with('status', __('core.invitation_used'));
        }

        $users->acceptInvitation($user, $request->string('name')->toString(), $request->string('password')->toString());

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        return redirect()->route('dashboard');
    }
}
