<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use App\Core\Users\UserService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitation extends Notification
{
    public function __construct(private readonly string $url) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $site = config()->string('app.name');

        return (new MailMessage)
            ->subject(__('core.mail.invitation_subject', ['site' => $site]))
            ->line(__('core.mail.invitation_text', ['site' => $site]))
            ->action(__('core.mail.invitation_action'), $this->url)
            ->line(__('core.mail.invitation_expiry', ['days' => UserService::INVITATION_DAYS]));
    }
}
