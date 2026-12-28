<?php

declare(strict_types=1);

namespace App\Content\Conditions;

use App\Core\Access\CapabilityRegistry;
use App\Core\Access\SignedIn;
use App\Core\Models\Role;
use App\Core\Models\User;

/** What the editor of the display conditions offers: accounts and rights. Only for developers. */
final readonly class ConditionOptions
{
    private const int MAX_USERS = 300;

    public function __construct(private CapabilityRegistry $capabilities, private SignedIn $signedIn) {}

    /** @return array{roles: list<array{value: string, label: string}>, capabilities: list<array{value: string, label: string}>, users: list<array{value: string, label: string}>} */
    public function all(): array
    {
        $capabilities = [];

        foreach ($this->capabilities->all() as $group => $items) {
            $name = $this->capabilities->groupLabel($group);

            foreach ($items as $item) {
                $capabilities[] = ['value' => $item['key'], 'label' => "{$name}: {$item['label']}"];
            }
        }

        return [
            'roles' => [
                ...Role::query()->orderBy('id')->get(['id', 'key', 'name'])->map(fn (Role $role): array => ['value' => $role->key, 'label' => $role->name])->all(),
                ...array_map(fn (string $kind): array => ['value' => $kind, 'label' => (string) __("content.accounts.{$kind}")], $this->signedIn->kinds()),
            ],
            'capabilities' => $capabilities,
            'users' => array_values(User::query()->orderBy('name')->limit(self::MAX_USERS)->get(['id', 'name'])->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])->all()),
        ];
    }
}
