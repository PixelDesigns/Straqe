<?php

declare(strict_types=1);

namespace App\Content\Access;

use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * People who may only change certain contents (D-181): the chosen entries in
 * every language, those of the chosen terms and of the terms below them, and
 * what they made themselves. What they may do with these is still decided by
 * their rights. Links to anything else stay possible.
 */
final class ContentScope
{
    public const int MAX = 200;

    /** @var array<string, list<string>> ids of the terms, by the chosen ones */
    private array $terms = [];

    public static function isLimited(User $user): bool
    {
        return $user->content_scope !== null && ! $user->role->isDeveloper();
    }

    public function covers(User $user, Entry $entry): bool
    {
        $scope = $user->content_scope;

        return ! self::isLimited($user)
            || $entry->author_id === $user->id
            || in_array($entry->translation_group, $scope['entries'] ?? [], true)
            || (($terms = $this->terms($scope['terms'] ?? [])) !== [] && $entry->terms()->whereKey($terms)->exists());
    }

    /** @param  Builder<Entry>  $entries */
    public function restrict(Builder $entries, User $user): void
    {
        if (! self::isLimited($user)) {
            return;
        }

        $scope = $user->content_scope;
        $entries->where(fn (Builder $any) => $any
            ->where('entries.author_id', $user->id)
            ->orWhereIn('entries.translation_group', $scope['entries'] ?? [])
            ->orWhereExists(fn (QueryBuilder $terms) => $terms->from('entry_term')->whereColumn('entry_term.entry_id', 'entries.id')->whereIn('entry_term.term_id', $this->terms($scope['terms'] ?? []))));
    }

    /**
     * @param  list<string>  $groups
     * @return list<string> in every language, with those below them
     */
    private function terms(array $groups): array
    {
        if ($groups === []) {
            return [];
        }

        return $this->terms[implode(' ', $groups)] ??= (function () use ($groups): array {
            /** @var list<string> $found */
            $found = Term::query()->whereIn('translation_group', $groups)->pluck('id')->all();
            $level = $found;

            while ($level !== []) {
                /** @var list<string> $level */
                $level = Term::query()->whereIn('parent_id', $level)->whereNotIn('id', $found)->pluck('id')->all();
                $found = [...$found, ...$level];
            }

            return $found;
        })();
    }
}
