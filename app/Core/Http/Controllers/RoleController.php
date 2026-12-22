<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Access\CapabilityRegistry;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\Requests\StoreRoleRequest;
use App\Core\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController
{
    public function __construct(
        private readonly CapabilityRegistry $capabilities,
        private readonly ActivityLogger $log,
    ) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Role::class);

        return Inertia::render('roles/Index', [
            'roles' => Role::query()->withCount('users')->orderBy('id')->get()->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'is_system' => $role->is_system,
                'is_developer' => $role->isDeveloper(),
                'requires_two_factor' => $role->requires_two_factor,
                'capability_count' => count($role->capabilities),
                'users_count' => (int) $role->users_count,
            ]),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Role::class);

        return $this->form(null);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        Gate::authorize('create', Role::class);

        $role = new Role($request->validated());
        $role->key = $this->uniqueKey($role->name);
        $role->save();
        $this->log->log('role.created', $role, ['name' => $role->name]);

        return $this->done('core.role_created');
    }

    public function edit(Role $role): Response
    {
        Gate::authorize('update', $role);

        return $this->form($role);
    }

    public function update(StoreRoleRequest $request, Role $role): RedirectResponse
    {
        Gate::authorize('update', $role);

        $role->fill($request->validated());

        if ($role->twoFactorIsFixed()) {
            $role->requires_two_factor = true;
        }

        $role->save();
        $this->log->log('role.updated', $role, ['name' => $role->name]);

        return $this->done('core.role_updated');
    }

    public function destroy(Role $role): RedirectResponse
    {
        Gate::authorize('delete', $role);

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => __('core.role_in_use')]);
        }

        $role->delete();
        $this->log->log('role.deleted', $role, ['name' => $role->name]);

        return $this->done('core.role_deleted');
    }

    private function form(?Role $role): Response
    {
        $groups = [];

        foreach ($this->capabilities->grantable() as $group => $keys) {
            $groups[] = [
                'label' => $this->capabilities->groupLabel($group),
                'items' => array_map(fn (string $key): array => ['key' => $key, 'label' => $this->capabilities->label($key)], $keys),
            ];
        }

        return Inertia::render('roles/Edit', [
            'role' => $role === null ? null : [
                'id' => $role->id,
                'name' => $role->name,
                // Without those of a content type that is not there any more.
                'capabilities' => array_values(array_intersect($role->capabilities, $this->capabilities->grantableKeys())),
                'requires_two_factor' => $role->requires_two_factor,
                'two_factor_is_fixed' => $role->twoFactorIsFixed(),
            ],
            'groups' => $groups,
        ]);
    }

    private function uniqueKey(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'role';
        $key = $base;

        for ($i = 2; Role::query()->where('key', $key)->exists(); $i++) {
            $key = "{$base}-{$i}";
        }

        return $key;
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return redirect()->route('roles.index');
    }
}
