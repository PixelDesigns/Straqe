<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use App\Core\Calendar\Moments;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A few days before somebody's access ends (D-181): to them, and to those who can prolong it. */
class AccessEnding extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $day  the last day (Y-m-d)
     * @param  string|null  $account  whose access it is; null in the letter to the person
     */
    public function __construct(
        private readonly string $day,
        private readonly ?string $account = null,
        private readonly ?string $usersUrl = null,
    ) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $day = Moments::day(CarbonImmutable::parse($this->day));
        $words = ['site' => config()->string('app.name'), 'day' => $day, 'account' => (string) $this->account];
        $to = $this->account === null ? 'own' : 'admin';
        $mail = (new MailMessage)
            ->subject(__("core.mail.access_{$to}_subject", $words))
            ->line(__("core.mail.access_{$to}_text", $words))
            ->line(__("core.mail.access_{$to}_how"));

        return $this->usersUrl === null ? $mail : $mail->action(__('core.mail.account_action'), $this->usersUrl);
    }
}
