<?php

declare(strict_types=1);

namespace App\Core\Settings;

use Illuminate\Contracts\Config\Repository;

/** Copies the saved settings into Laravel's configuration. */
final readonly class RuntimeConfiguration
{
    public function __construct(private Settings $settings, private Repository $config) {}

    public function apply(): void
    {
        $this->config->set([
            'app.name' => $this->settings->string('site.name'),
            'session.lifetime' => $this->settings->integer('security.session_lifetime'),
        ]);

        $this->applyMail();
    }

    public function applyMail(): void
    {
        $this->config->set('mail.from', [
            'address' => $this->settings->string('mail.from_address') ?: 'noreply@localhost',
            'name' => $this->settings->string('mail.from_name') ?: $this->settings->string('site.name'),
        ]);

        if (! $this->mailIsConfigured()) {
            return;
        }

        $this->config->set([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                // "smtps" is implicit TLS, "smtp" upgrades with STARTTLS.
                'scheme' => $this->settings->string('mail.encryption') === 'tls' ? 'smtps' : 'smtp',
                'require_tls' => $this->settings->string('mail.encryption') === 'starttls',
                'host' => $this->settings->string('mail.host'),
                'port' => $this->settings->integer('mail.port'),
                'username' => $this->settings->string('mail.username') ?: null,
                'password' => $this->settings->string('mail.password') ?: null,
                'timeout' => 10,
            ],
        ]);
    }

    public function mailIsConfigured(): bool
    {
        return $this->settings->string('mail.host') !== '';
    }
}
