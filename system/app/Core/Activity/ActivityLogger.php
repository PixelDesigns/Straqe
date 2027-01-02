<?php

declare(strict_types=1);

namespace App\Core\Activity;

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Never pass secrets in $meta: passwords, tokens and keys do not belong in the log. */
final class ActivityLogger
{
    private const int IP_DAYS = 90;

    /** @param array<string, mixed> $meta */
    public function log(string $action, ?Model $subject = null, array $meta = [], ?User $user = null): void
    {
        $user ??= Auth::user();

        ActivityLogEntry::create([
            'user_id' => $user?->getKey(),
            'action' => $action,
            'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject === null ? null : Value::string($subject->getKey()),
            'meta' => $meta,
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }

    public function prune(int $days): void
    {
        ActivityLogEntry::query()->where('created_at', '<', now()->subDays($days))->delete();
        // The IP address is only needed for a while (M10.4).
        ActivityLogEntry::query()->where('created_at', '<', now()->subDays(self::IP_DAYS))->whereNotNull('ip')->update(['ip' => null]);
    }
}
