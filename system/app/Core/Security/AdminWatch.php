<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Notifications\AccountAlert;
use App\Core\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Notification;

/**
 * The accounts with full rights as the system itself left them (D-124).
 * Every change made in the admin is noted here (and told by AccountAlerts),
 * so what differs at night was written straight into the database. The note
 * is encrypted: whoever reaches only the database cannot adjust it.
 */
final readonly class AdminWatch
{
    public const string SETTING = 'system.known_admins';

    /** A change of anything else is no matter of this. */
    private const array WATCHED = ['role_id', 'email', 'password', 'status', 'two_factor_secret', 'two_factor_confirmed_at', 'access_until', 'exceptions', 'content_scope'];

    public function __construct(private Settings $settings, private ActivityLogger $log, private AdminLanguage $languages) {}

    /** An account was made or changed by the system. */
    public function remember(User $user): void
    {
        if (! $user->wasRecentlyCreated && ! $user->wasChanged(self::WATCHED)) {
            return;
        }

        $known = $this->known();

        if ($known === null) {
            $this->settings->set([self::SETTING => $this->current()]);

            return;
        }

        // The account was not as we left it before this change: somebody who got
        // in through the database must not become known by setting up the login.
        if (! $user->wasRecentlyCreated && ($known[$user->id] ?? null) !== self::before($user)) {
            $this->check();

            return;
        }

        $fresh = User::query()->with('role')->find($user->id);
        $id = $user->id;
        $entry = $fresh !== null && self::hasFullRights($fresh) ? self::note($fresh) : null;

        if (($known[$id] ?? null) === $entry) {
            return;
        }

        if ($entry === null) {
            unset($known[$id]);
        } else {
            $known[$id] = $entry;
        }

        $this->settings->set([self::SETTING => $known]);
    }

    public function forget(User $user): void
    {
        $known = $this->known();

        if ($known !== null && isset($known[$user->id])) {
            unset($known[$user->id]);
            $this->settings->set([self::SETTING => $known]);
        }
    }

    /**
     * Compares the accounts with the note, every night. Told once: from then
     * on the present state is the known one.
     *
     * @return list<array{string, array<string, string>}> the accounts that differ: the text in core.mail and what goes into it
     */
    public function check(): array
    {
        $known = $this->known();
        $current = $this->current();

        if ($known === $current) {
            return [];
        }

        $this->settings->set([self::SETTING => $current]);

        // The first night, or another APP_KEY: there is nothing to compare with.
        if ($known === null) {
            return [];
        }

        $differ = [];

        foreach ($current as $id => $entry) {
            $before = $known[$id] ?? null;

            if ($before === null) {
                $differ[] = ['account_unknown_new', ['email' => $entry['email']]];
            } elseif ($before !== $entry) {
                $differ[] = $before['email'] === $entry['email']
                    ? ['account_unknown_changed', ['email' => $entry['email']]]
                    : ['account_unknown_email', ['old' => $before['email'], 'email' => $entry['email']]];
            }
        }

        foreach (array_diff_key($known, $current) as $entry) {
            $differ[] = ['account_unknown_gone', ['email' => $entry['email']]];
        }

        if ($differ === []) {
            return [];
        }

        $this->log->log('auth.unknown_admin', meta: ['count' => count($differ)]);
        // To the addresses known before: a new one may be the intruder's.
        foreach (array_unique(array_column($known === [] ? $current : $known, 'email')) as $email) {
            Notification::route('mail', $email)->notify(new AccountAlert('unknown', $differ, null, route('users.index'))->locale($this->languages->ofAddress($email)));
        }

        return $differ;
    }

    /** @return array<int, array{email: string, print: string}>|null by the account's id; null when nothing is noted */
    private function known(): ?array
    {
        try {
            $known = $this->settings->get(self::SETTING);
        } catch (DecryptException) {
            return null;
        }

        /** @var array<int, array{email: string, print: string}>|null */
        return is_array($known) ? $known : null;
    }

    /** @return array<int, array{email: string, print: string}> */
    private function current(): array
    {
        return User::query()->with('role')->whereHas('role', fn ($roles) => $roles->whereIn('key', AccountAlerts::FULL_RIGHTS))->orderBy('id')->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => self::note($user)])->all();
    }

    /** @return array{email: string, print: string}|null as it was before the change being saved */
    private static function before(User $user): ?array
    {
        $before = (new User)->setRawAttributes($user->getRawOriginal(), true);

        return self::hasFullRights($before) ? self::note($before) : null;
    }

    private static function hasFullRights(User $user): bool
    {
        return in_array($user->role->key, AccountAlerts::FULL_RIGHTS, true);
    }

    /** @return array{email: string, print: string} */
    private static function note(User $user): array
    {
        return [
            'email' => $user->email,
            'print' => hash('sha256', implode('|', [
                $user->role->key, $user->password, $user->status->value, (string) $user->two_factor_secret, $user->two_factor_confirmed_at === null ? '0' : '1',
                // Only where there is one: a note taken before these existed stays good.
                ...array_filter([$user->access_until, ...array_map(json_encode(...), array_filter([$user->exceptions, $user->content_scope], is_array(...)))]),
            ])),
        ];
    }
}
