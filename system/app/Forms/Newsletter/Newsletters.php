<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use App\Core\Settings\Settings;

/** The newsletter services and their keys (Settings → Integrations). */
final readonly class Newsletters
{
    /** @var array<string, class-string<NewsletterProvider>> */
    public const array PROVIDERS = [
        'mailchimp' => Mailchimp::class,
        'mailerlite' => MailerLite::class,
        'brevo' => Brevo::class,
        'sender' => Sender::class,
    ];

    public function __construct(private Settings $settings) {}

    public static function setting(string $provider): string
    {
        return "newsletter.{$provider}.key";
    }

    public function provider(string $name): ?NewsletterProvider
    {
        $class = self::PROVIDERS[$name] ?? null;

        return $class === null ? null : app($class);
    }

    public function key(string $provider): string
    {
        return isset(self::PROVIDERS[$provider]) ? $this->settings->string(self::setting($provider)) : '';
    }

    /** @return list<string> the services with a key */
    public function configured(): array
    {
        return array_values(array_filter(array_keys(self::PROVIDERS), fn (string $provider): bool => $this->key($provider) !== ''));
    }
}
