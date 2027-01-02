<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Models\SavedFilter;
use App\Content\Schema\ContentType;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The kept filters above the lists (D-182). One for everybody takes the right to the general settings. */
final class SavedFilterController
{
    public const int MAX = 20;

    public const string SHARE = 'settings.general';

    public function store(Request $request, ContentType $contentType): RedirectResponse
    {
        Gate::authorize($contentType->capability('view'));
        $user = $this->user($request);
        $valid = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'shared' => ['boolean'],
            'filters' => ['required', 'array:search,status,term,author,from,to,sort,direction,show,locale,collection'],
            'filters.search' => ['string', 'max:100'],
            'filters.status' => ['string', 'in:published,draft,scheduled,private,trash'],
            'filters.term' => ['string', 'max:26'],
            'filters.author' => ['integer', 'min:1'],
            'filters.from' => ['date_format:Y-m-d'],
            'filters.to' => ['date_format:Y-m-d'],
            'filters.sort' => ['string', 'max:64'],
            'filters.direction' => ['string', 'in:asc,desc'],
            'filters.show' => ['string', 'in:not_in_menu,noindex'],
            'filters.collection' => ['string', 'max:26'],
            'filters.locale' => ['string', 'max:12'],
        ]);
        $shared = $request->boolean('shared');
        abort_if($shared && ! $user->hasCapability(self::SHARE), 403);
        $owner = $shared ? null : $user->id;
        $name = trim(Value::string($valid['name']));
        $kept = SavedFilter::query()->where('type_key', $contentType->key)->where('user_id', $owner);

        if ((clone $kept)->where('name', '!=', $name)->count() >= self::MAX) {
            throw ValidationException::withMessages(['name' => __('content.filters.too_many', ['max' => self::MAX])]);
        }

        // The same name again: the filter under it changes.
        $filter = $kept->where('name', $name)->first() ?? new SavedFilter(['type_key' => $contentType->key, 'user_id' => $owner]);
        $filter->fill(['name' => $name, 'filters' => $valid['filters']])->save();

        return back();
    }

    public function destroy(Request $request, ContentType $contentType, SavedFilter $filter): RedirectResponse
    {
        Gate::authorize($contentType->capability('view'));
        abort_unless($filter->type_key === $contentType->key, 404);
        abort_unless(self::mayDelete($filter, $this->user($request)), 403);
        $filter->delete();

        return back();
    }

    /** @return list<array{id: string, name: string, filters: object, shared: bool, can_delete: bool}> what the user sees above the list, those of everybody first */
    public static function of(ContentType $type, User $user): array
    {
        return array_values(SavedFilter::query()->where('type_key', $type->key)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->orderByRaw('user_id is not null')->orderBy('name')->get()
            ->map(fn (SavedFilter $filter): array => [
                'id' => $filter->id,
                'name' => $filter->name,
                'filters' => (object) $filter->filters,
                'shared' => $filter->user_id === null,
                'can_delete' => self::mayDelete($filter, $user),
            ])->all());
    }

    private static function mayDelete(SavedFilter $filter, User $user): bool
    {
        return $filter->user_id === null ? $user->hasCapability(self::SHARE) : $filter->user_id === $user->id;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
