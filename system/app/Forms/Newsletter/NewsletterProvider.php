<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

/**
 * One newsletter service (Mailchimp, MailerLite, Brevo, Sender), spoken to
 * over its own HTTP API: no package of its own (D-086).
 */
interface NewsletterProvider
{
    /**
     * The lists (audiences, groups) of the account; also tells whether the key works.
     *
     * @return list<array{id: string, name: string}>
     *
     * @throws NewsletterException
     */
    public function lists(string $key): array;

    /**
     * @param  array{double_optin: bool, tags: list<string>, template: string, redirect: string}  $options
     *
     * @throws NewsletterException
     */
    public function subscribe(string $key, string $list, Subscriber $subscriber, array $options): void;
}
