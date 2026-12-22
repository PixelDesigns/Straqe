<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Sender.net API v2. Confirmation follows the group's own setting in Sender. */
final class Sender implements NewsletterProvider
{
    public function lists(string $key): array
    {
        $response = $this->client($key)->get('groups', ['limit' => 100]);
        self::check($response);

        return array_values(array_map(fn (array $group): array => ['id' => (string) $group['id'], 'name' => (string) ($group['title'] ?? $group['name'] ?? $group['id'])], (array) $response->json('data', [])));
    }

    public function subscribe(string $key, string $list, Subscriber $subscriber, array $options): void
    {
        self::check($this->client($key)->post('subscribers', array_filter([
            'email' => $subscriber->email,
            'firstname' => $subscriber->firstName,
            'lastname' => $subscriber->lastName,
            'groups' => [$list],
            'trigger_automation' => true,
        ], fn (mixed $value): bool => $value !== '')));
    }

    private function client(string $key): PendingRequest
    {
        return Http::baseUrl('https://api.sender.net/v2/')->withToken($key)->acceptJson()->timeout(15);
    }

    private static function check(Response $response): void
    {
        if ($response->failed()) {
            throw new NewsletterException((string) ($response->json('message') ?? 'HTTP '.$response->status()));
        }
    }
}
