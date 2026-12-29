<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the site's administrators (M11.3): an account with full rights was
 * made or changed. If they did not do it, the account may be taken over.
 * "unknown": the nightly look found a change the admin knows nothing of.
 */
class AccountAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'created'|'granted'|'promoted'|'email'|'password'|'unknown'  $what
     * @param  string|list<array{string, array<string, string>}>  $account  or what differs, by its text in core.mail: each letter is in the language of who gets it
     * @param  string|null  $by  null: the system
     */
    public function __construct(
        private readonly string $what,
        private readonly string|array $account,
        private readonly ?string $by,
        private readonly string $usersUrl,
    ) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $account = is_string($this->account)
            ? $this->account
            : implode('; ', array_map(fn (array $line): string => (string) __("core.mail.{$line[0]}", $line[1]), $this->account));
        $by = $this->by ?? (string) __($this->what === 'unknown' ? 'core.mail.account_unknown_by' : 'core.mail.account_by_system');

        return (new MailMessage)
            ->subject(__("core.mail.account_{$this->what}_subject", ['site' => config()->string('app.name')]))
            ->line(__("core.mail.account_{$this->what}_text", ['account' => $account]))
            ->line(__('core.mail.account_by', ['by' => $by, 'time' => now()->format('Y-m-d H:i')]))
            ->line(__('core.mail.account_warning'))
            ->action(__('core.mail.account_action'), $this->usersUrl);
    }
}
