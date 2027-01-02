<?php

declare(strict_types=1);

namespace App\Core\Access;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\Role;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;

/** Roles in a file, from one site to the next (D-181). The developer role is the same everywhere, so it stays out. */
final readonly class RoleTransfer
{
    public const int VERSION = 1;

    public const int MAX_ROLES = 50;

    public function __construct(private CapabilityRegistry $capabilities, private ActivityLogger $log) {}

    /** @return array{straqe: string, version: int, roles: list<array{key: string, name: string, requires_two_factor: bool, capabilities: list<string>}>} */
    public function export(): array
    {
        return [
            'straqe' => 'roles',
            'version' => self::VERSION,
            'roles' => array_values(Role::query()->whereNot('key', Role::DEVELOPER)->orderBy('id')->get()->map(fn (Role $role): array => [
                'key' => $role->key,
                // As it is stored: a built-in name is said in the language of the reader.
                'name' => Value::string($role->getRawOriginal('name')),
                'requires_two_factor' => $role->requires_two_factor,
                'capabilities' => $role->capabilities,
            ])->all()),
        ];
    }

    /**
     * A role with the same key is replaced, for everybody who has it. Only
     * rights this site knows and may hand out are taken over.
     *
     * @param  list<array{key: string, name: string, requires_two_factor: bool, capabilities: list<string>}>  $roles
     * @return array{roles: int, skipped: list<string>} the rights that were left out
     */
    public function import(array $roles): array
    {
        $known = $this->capabilities->grantableKeys();
        $skipped = [];

        DB::transaction(function () use ($roles, $known, &$skipped): void {
            foreach ($roles as $given) {
                if ($given['key'] === Role::DEVELOPER) {
                    continue;
                }

                $role = Role::query()->where('key', $given['key'])->first() ?? new Role;
                $isNew = ! $role->exists;

                if ($isNew) {
                    $role->key = $given['key'];
                }

                $role->name = $given['name'];
                $role->capabilities = array_values(array_unique(array_intersect($given['capabilities'], $known)));
                $role->requires_two_factor = $given['requires_two_factor'] || $role->twoFactorIsFixed();
                $role->save();
                $skipped = [...$skipped, ...array_diff($given['capabilities'], $known)];
                $this->log->log($isNew ? 'role.created' : 'role.updated', $role, ['name' => $role->name]);
            }
        });

        return ['roles' => count($roles), 'skipped' => array_values(array_unique($skipped))];
    }
}
