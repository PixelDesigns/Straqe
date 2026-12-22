<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TestMail extends Notification
{
    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject(__('core.mail.test_subject', ['site' => config()->string('app.name')]))
            ->line(__('core.mail.test_text'));
    }
}
