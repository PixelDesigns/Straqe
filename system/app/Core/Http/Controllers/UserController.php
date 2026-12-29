<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Http\Requests\StoreUserRequest;
use App\Core\Language\AdminLanguage;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use App\Core\Users\Avatars;
use App\Core\Users\UserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController
{
    public function __construct(private readonly UserService $users, private readonly Avatars $avatars) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $viewer */
        $viewer = $request->user();
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        $users = User::query()
            ->with('role')
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'email'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $this->avatars->shown($user),
                'role' => ['id' => $user->role->id, 'name' => $user->role->name],
                'language' => $user->locale,
                // Judged by the day: nothing has to be switched when it comes.
                'status' => $user->status !== UserStatus::Disabled && $user->accessEnded() ? 'ended' : $user->status->value,
                'access_until' => $user->access_until,
                'has_exceptions' => $user->granted() !== [] || $user->denied() !== [],
                'is_limited' => $user->content_scope !== null,
                'two_factor' => $user->hasEnabledTwoFactorAuthentication(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'can' => [
                    'update' => $viewer->can('update', $user),
                    'rights' => ! $user->role->isDeveloper() && $viewer->can('update', $user),
                    'delete' => $viewer->can('delete', $user),
                    'resend' => $viewer->can('resendInvitation', $user),
                ],
                'invitation_url' => $viewer->can('resendInvitation', $user) ? $this->users->invitationUrl($user) : null,
            ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'search' => $search,
            'roles' => Role::query()->orderBy('id')->get()
                ->filter(fn (Role $role): bool => $viewer->can('assign', $role))
                ->map(fn (Role $role): array => ['id' => $role->id, 'name' => $role->name, 'is_developer' => $role->isDeveloper()])
                ->values(),
            'languages' => AdminLanguage::ALL,
            'canInvite' => $viewer->can('invite', User::class),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        Gate::authorize('invite', User::class);

        $user = $this->users->invite(
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->role(),
            $request->language(),
            $request->until(),
        );

        return $this->invitationResult($this->users->sendInvitation($user));
    }

    public function update(StoreUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $this->users->update(
            $user,
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->role(),
            $request->language(),
            $request->until(),
        );

        return $this->done('core.user_updated');
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $this->users->delete($user);

        return $this->done('core.user_deleted');
    }

    public function resendInvitation(User $user): RedirectResponse
    {
        Gate::authorize('resendInvitation', $user);

        return $this->invitationResult($this->users->sendInvitation($user));
    }

    public function disable(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $this->users->disable($user);

        return $this->done('core.user_disabled');
    }

    public function enable(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        abort_unless($user->status === UserStatus::Disabled, 409);

        $this->users->enable($user);

        return $this->done('core.user_enabled');
    }

    public function resetTwoFactor(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $this->users->resetTwoFactor($user);

        return $this->done('core.two_factor_reset');
    }

    private function invitationResult(bool $sent): RedirectResponse
    {
        return $sent
            ? $this->done('core.invitation_sent')
            : $this->done('core.invitation_not_sent', 'warning');
    }

    private function done(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => __($message)]);

        return back();
    }
}
