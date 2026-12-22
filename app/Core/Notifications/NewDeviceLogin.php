<?php

declare(strict_types=1);

namespace App\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewDeviceLogin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $time,
        private readonly string $ip,
        private readonly string $device,
        private readonly string $securityUrl,
    ) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject(__('core.mail.new_device_subject', ['site' => config()->string('app.name')]))
            ->line(__('core.mail.new_device_text'))
            ->line(__('core.mail.new_device_details', ['time' => $this->time, 'ip' => $this->ip, 'device' => $this->device]))
            ->line(__('core.mail.new_device_warning'))
            ->action(__('core.mail.new_device_action'), $this->securityUrl);
    }
}
