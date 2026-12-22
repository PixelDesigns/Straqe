<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Models\Entry;
use App\Core\Models\User;

/** Shows when somebody else has the entry open. The editor renews it regularly. */
final class EntryLock
{
    private const int EXPIRES_AFTER_SECONDS = 120;

    /** Who holds it, when it is not the given user. */
    public function heldByOther(Entry $entry, User $user): ?User
    {
        if ($entry->locked_by === null
            || $entry->locked_by === $user->id
            || $entry->locked_at === null
            || $entry->locked_at->lt(now()->subSeconds(self::EXPIRES_AFTER_SECONDS))
        ) {
            return null;
        }

        return $entry->lockedBy;
    }

    /** @return User|null the other holder, when it could not be taken */
    public function acquire(Entry $entry, User $user, bool $force = false): ?User
    {
        $other = $force ? null : $this->heldByOther($entry, $user);

        if ($other === null) {
            $this->write($entry, $user->id);
        }

        return $other;
    }

    public function release(Entry $entry, User $user): void
    {
        if ($entry->locked_by === $user->id) {
            $this->write($entry, null);
        }
    }

    /** Past the model, so "last modified" does not change. */
    private function write(Entry $entry, ?int $userId): void
    {
        $values = ['locked_by' => $userId, 'locked_at' => $userId === null ? null : now()];
        Entry::query()->withoutGlobalScope(Entry::SAVED)->toBase()->where('id', $entry->id)->update($values);
        $entry->forceFill($values)->syncOriginalAttributes(array_keys($values));
        $entry->unsetRelation('lockedBy');
    }
}
