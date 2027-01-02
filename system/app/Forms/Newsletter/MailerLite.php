<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use App\Core\System\Value;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * MailerLite (connect.mailerlite.com). Whether a new subscriber has to
 * confirm is the account's own setting ("double opt-in for API").
 */
final class MailerLite implements NewsletterProvider
{
    public function lists(string $key): array
    {
        $response = $this->client($key)->get('groups', ['limit' => 100]);
        self::check($response);

        return array_map(fn (array $group): array => ['id' => Value::string($group['id']), 'name' => Value::string($group['name'])], Value::rows($response->json('data')));
    }

    public function subscribe(string $key, string $list, Subscriber $subscriber, array $options): void
    {
        self::check($this->client($key)->post('subscribers', [
            'email' => $subscriber->email,
            'fields' => array_filter(['name' => $subscriber->firstName, 'last_name' => $subscriber->lastName]),
            'groups' => [$list],
        ]));
    }

    private function client(string $key): PendingRequest
    {
        return Http::baseUrl('https://connect.mailerlite.com/api/')->withToken($key)->acceptJson()->timeout(15);
    }

    private static function check(Response $response): void
    {
        if ($response->failed()) {
            throw new NewsletterException(Value::string($response->json('message') ?? 'HTTP '.$response->status()));
        }
    }
}
