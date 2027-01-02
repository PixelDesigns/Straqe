<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Access\AccessCheck;
use App\Core\Access\CapabilityRegistry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Security\SecurityReview;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Felhasználók → Jogosultságok (D-124): why somebody cannot see something, the rights of the roles, and a look at who holds the keys. */
final readonly class AccessController
{
    public function show(AccessCheck $access, CapabilityRegistry $capabilities, SecurityReview $review): Response
    {
        $roles = Role::query()->withCount('users')->orderBy('id')->get();

        return Inertia::render('users/Access', [
            'users' => User::query()->with('role')->orderBy('name')->get()->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->name]),
            'subjects' => $access->subjects(),
            'roles' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'users_count' => (int) $role->users_count,
                'can_edit' => Gate::allows('update', $role),
            ]),
            'groups' => array_map(fn (string $group, array $items): array => [
                'label' => $capabilities->groupLabel($group),
                'items' => array_map(fn (array $item): array => [
                    ...$item,
                    'powerful' => $item['developer_only'] || in_array($item['key'], CapabilityRegistry::POWERFUL, true),
                    'roles' => $roles->filter(fn (Role $role): bool => $role->allows($item['key']))->pluck('id')->values(),
                ], $items),
            ], array_keys($capabilities->all()), array_values($capabilities->all())),
            'checks' => $review->checks(),
        ]);
    }

    public function explain(Request $request, AccessCheck $access): JsonResponse
    {
        $input = $request->validate(['user' => ['required', 'integer', 'exists:users,id'], 'subject' => ['required', 'string', 'max:150']]);
        $answer = $access->explain(User::query()->with('role')->findOrFail(Value::int($input['user'])), Value::string($input['subject']));
        abort_if($answer === null, 404);

        return response()->json($answer);
    }
}
