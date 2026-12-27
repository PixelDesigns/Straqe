<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To those who can install it: there is a new version of Straqe (D-163). */
class UpdateAvailable extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $version, private readonly string $updateUrl) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $words = ['site' => config()->string('app.name'), 'version' => $this->version];

        return (new MailMessage)
            ->subject(__('core.mail.update_subject', $words))
            ->line(__('core.mail.update_text', $words))
            ->line(__('core.mail.update_how'))
            ->action(__('core.mail.update_action'), $this->updateUrl);
    }
}
