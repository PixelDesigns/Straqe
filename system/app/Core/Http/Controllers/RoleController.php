<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Access\CapabilityRegistry;
use App\Core\Access\RoleTransfer;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\Requests\StoreRoleRequest;
use App\Core\Models\Role;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                'key' => $role->key,
                'name' => $role->name,
                'is_system' => $role->is_system,
                'is_developer' => $role->isDeveloper(),
                'requires_two_factor' => $role->requires_two_factor,
                'capability_count' => count($role->capabilities),
                'users_count' => (int) $role->users_count,
            ]),
        ]);
    }

    public function export(RoleTransfer $transfer): StreamedResponse
    {
        Gate::authorize('viewAny', Role::class);
        $data = $transfer->export();

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'straqe-roles.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /** The browser reads the file and sends the roles that were ticked. */
    public function import(Request $request, RoleTransfer $transfer): RedirectResponse
    {
        Gate::authorize('create', Role::class);
        $input = $request->validate([
            'roles' => ['required', 'array', 'list', 'max:'.RoleTransfer::MAX_ROLES],
            'roles.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'distinct', Rule::notIn([Role::DEVELOPER])],
            'roles.*.name' => ['required', 'string', 'max:100'],
            'roles.*.requires_two_factor' => ['required', 'boolean'],
            'roles.*.capabilities' => ['present', 'array', 'list', 'max:1000'],
            'roles.*.capabilities.*' => ['string', 'max:150'],
        ]);
        $result = $transfer->import(array_map(fn (array $role): array => [
            'key' => Value::string($role['key']),
            'name' => Value::string($role['name']),
            'requires_two_factor' => (bool) $role['requires_two_factor'],
            'capabilities' => Value::strings($role['capabilities']),
        ], Value::rows($input['roles'])));
        Inertia::flash('toast', [
            'type' => $result['skipped'] === [] ? 'success' : 'info',
            'message' => __('core.roles_imported', ['count' => $result['roles']]).($result['skipped'] === [] ? '' : ' '.__('core.roles_import_skipped', ['count' => count($result['skipped'])])),
        ]);

        return redirect()->route('roles.index');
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
