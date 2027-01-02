<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use App\Core\System\Value;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Mailchimp Marketing API 3.0; the key ends in its data centre ("…-us21"). */
final class Mailchimp implements NewsletterProvider
{
    public function lists(string $key): array
    {
        $response = $this->client($key)->get('lists', ['count' => 100, 'fields' => 'lists.id,lists.name']);
        self::check($response);

        return array_map(fn (array $list): array => ['id' => Value::string($list['id']), 'name' => Value::string($list['name'])], Value::rows($response->json('lists')));
    }

    public function subscribe(string $key, string $list, Subscriber $subscriber, array $options): void
    {
        $member = 'lists/'.rawurlencode($list).'/members/'.md5(mb_strtolower($subscriber->email));
        // Someone already on the list stays as they are; a new one waits for the confirmation mail.
        $response = $this->client($key)->put($member, [
            'email_address' => $subscriber->email,
            'status_if_new' => $options['double_optin'] ? 'pending' : 'subscribed',
            'merge_fields' => array_filter(['FNAME' => $subscriber->firstName, 'LNAME' => $subscriber->lastName]),
        ]);
        self::check($response);

        if ($options['tags'] !== []) {
            self::check($this->client($key)->post($member.'/tags', ['tags' => array_map(fn (string $tag): array => ['name' => $tag, 'status' => 'active'], $options['tags'])]));
        }
    }

    private function client(string $key): PendingRequest
    {
        $centre = str_contains($key, '-') ? substr($key, strrpos($key, '-') + 1) : '';

        if (preg_match('/^[a-z]{2}\d{1,3}$/', $centre) !== 1) {
            throw new NewsletterException((string) __('forms.newsletter.mailchimp_key'));
        }

        return Http::baseUrl("https://{$centre}.api.mailchimp.com/3.0/")->withBasicAuth('cms', $key)->acceptJson()->timeout(15);
    }

    private static function check(Response $response): void
    {
        if ($response->failed()) {
            throw new NewsletterException(Value::string($response->json('detail') ?? $response->json('title') ?? 'HTTP '.$response->status()));
        }
    }
}
