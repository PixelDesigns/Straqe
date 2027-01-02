<?php

declare(strict_types=1);

namespace App\Content\Policies;

use App\Content\Access\ContentScope;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;

class EntryPolicy
{
    /** What is on the site may only be changed by someone who may publish. */
    public function update(User $user, Entry $entry): bool
    {
        return ! $entry->isTrashed()
            && $user->hasCapability($this->capability($entry, 'edit'))
            && $this->mayTouch($user, $entry)
            && (! $entry->status->isReleased() || $this->publish($user, $entry));
    }

    public function publish(User $user, Entry $entry): bool
    {
        return $user->hasCapability($this->capability($entry, 'publish')) && $this->mayTouch($user, $entry);
    }

    /** A copy shows everything the original has: only of what the user may work on. */
    public function copy(User $user, Entry $entry): bool
    {
        return ! $entry->isTrashed() && $user->hasCapability($this->capability($entry, 'edit')) && $this->mayTouch($user, $entry);
    }

    /** In the trash it is off the site: of what is on it, that is for someone who may publish. */
    public function delete(User $user, Entry $entry): bool
    {
        return $user->hasCapability($this->capability($entry, 'delete')) && $this->mayTouch($user, $entry)
            && (! $entry->status->isReleased() || $this->publish($user, $entry));
    }

    private function capability(Entry $entry, string $action): string
    {
        return app(SchemaRepository::class)->get()->type($entry->type)?->capability($action) ?? "entries.{$entry->type}.{$action}";
    }

    private function mayTouch(User $user, Entry $entry): bool
    {
        // Chosen contents (D-181) are as good as their own; the others are closed, whatever the role says.
        return ContentScope::isLimited($user)
            ? app(ContentScope::class)->covers($user, $entry)
            : $entry->author_id === $user->id || $user->hasCapability($this->capability($entry, 'edit_others'));
    }
}
