<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Access\ContentScope;
use App\Content\Entries\EntryForm;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\Schema\SchemaRepository;
use App\Core\Access\CapabilityRegistry;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Core\Users\AccessRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Felhasználók → Egyéni jogok (D-181): what is different for one person. */
final readonly class UserRightsController
{
    public function __construct(private CapabilityRegistry $capabilities, private SchemaRepository $schema, private Locales $locales) {}

    public function show(Request $request, User $user, EntryForm $form): Response
    {
        $this->authorize($user);
        /** @var User $viewer */
        $viewer = $request->user();
        $groups = [];

        foreach ($this->capabilities->grantable() as $group => $keys) {
            $keys = array_values(array_intersect($keys, $this->capabilities->singleKeys()));
            $keys === [] ?: $groups[] = [
                'label' => $this->capabilities->groupLabel($group),
                'items' => array_map(fn (string $key): array => [
                    'key' => $key,
                    'label' => $this->capabilities->label($key),
                    'powerful' => in_array($key, CapabilityRegistry::POWERFUL, true),
                    'of_role' => $user->role->allows($key),
                    'can_give' => $viewer->hasCapability($key),
                ], $keys),
            ];
        }

        $scope = $user->content_scope;

        return Inertia::render('users/Rights', [
            'person' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->name],
            'groups' => $groups,
            'rights' => array_values(array_filter($this->capabilities->singleKeys(), fn (string $key): bool => Role::has($user->granted(), $key) || ($user->role->allows($key) && ! Role::has($user->denied(), $key)))),
            'limited' => $scope !== null,
            'entries' => $this->representatives(Entry::query()->whereIn('translation_group', $scope['entries'] ?? [])->get(['id', 'title', 'type', 'path', 'locale', 'translation_group']))
                ->map(fn (Entry $entry): array => $form->option($entry))->values(),
            'terms' => $this->representatives(Term::query()->whereIn('translation_group', $scope['terms'] ?? [])->get(['id', 'locale', 'translation_group']))->pluck('id')->values(),
            'taxonomies' => array_values(array_filter(array_map(fn ($taxonomy): array => [
                'key' => $taxonomy->key,
                'plural' => $taxonomy->plural,
                'singular' => $taxonomy->singular,
                'hierarchical' => $taxonomy->hierarchical,
                'can_create' => false,
                'terms' => array_map(fn (array $row): array => ['id' => $row['term']->id, 'name' => $row['term']->name, 'depth' => $row['depth']], EntryForm::termTree($taxonomy->key, $this->locales->default())),
            ], array_values($this->schema->get()->taxonomies)), fn (array $taxonomy): bool => $taxonomy['terms'] !== [])),
            'types' => array_keys(array_filter($this->schema->get()->types, fn ($type): bool => $type->access === null)),
        ]);
    }

    public function update(Request $request, User $user, AccessRules $rules): RedirectResponse
    {
        $this->authorize($user);
        /** @var User $viewer */
        $viewer = $request->user();
        $input = $request->validate([
            'rights' => ['present', 'array'],
            // Nobody hands out what they do not have.
            'rights.*' => ['string', 'distinct', Rule::in($this->capabilities->singleKeys()), function (string $attribute, mixed $key, Closure $fail) use ($viewer, $user): void {
                is_string($key) && ! $viewer->hasCapability($key) && ! $user->role->allows($key) && $fail(__('core.right_not_yours'));
            }],
            'limited' => ['required', 'boolean'],
            'entries' => ['present', 'array', 'max:'.ContentScope::MAX],
            'entries.*' => ['ulid'],
            'terms' => ['present', 'array', 'max:'.ContentScope::MAX],
            'terms.*' => ['ulid'],
        ]);
        $ids = fn (string $key): array => array_map(strtolower(...), Value::strings($input[$key]));
        $groups = fn (Collection $found): array => array_values(array_unique(Value::strings($found->all())));

        $rules->save($user, Value::strings($input['rights']), $request->boolean('limited') ? [
            'entries' => $groups(Entry::query()->whereKey($ids('entries'))->pluck('translation_group')),
            'terms' => $groups(Term::query()->whereKey($ids('terms'))->pluck('translation_group')),
        ] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.user_updated')]);

        return redirect()->route('users.index');
    }

    private function authorize(User $user): void
    {
        Gate::authorize('update', $user);
        // A developer reaches everything, always.
        abort_if($user->role->isDeveloper(), 404);
    }

    /**
     * One of each translation group: that of the default language, if there is one.
     *
     * @template T of Entry|Term
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, T>  $found
     * @return Collection<int, T>
     */
    private function representatives($found)
    {
        return $found->sortByDesc(fn (Entry|Term $item): bool => $item->locale === $this->locales->default())->unique('translation_group')->values()->toBase();
    }
}
