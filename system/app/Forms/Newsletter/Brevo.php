<?php

declare(strict_types=1);

namespace App\Forms\Newsletter;

use App\Core\System\Value;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Brevo (formerly Sendinblue) API v3. Double opt-in needs one of the account's DOI templates. */
final class Brevo implements NewsletterProvider
{
    public function lists(string $key): array
    {
        $response = $this->client($key)->get('contacts/lists', ['limit' => 50, 'offset' => 0]);
        self::check($response);

        return array_map(fn (array $list): array => ['id' => Value::string($list['id']), 'name' => Value::string($list['name'])], Value::rows($response->json('lists')));
    }

    public function subscribe(string $key, string $list, Subscriber $subscriber, array $options): void
    {
        $attributes = array_filter(['FIRSTNAME' => $subscriber->firstName, 'LASTNAME' => $subscriber->lastName]);

        if ($options['double_optin'] && ctype_digit($options['template'])) {
            self::check($this->client($key)->post('contacts/doubleOptinConfirmation', [
                'email' => $subscriber->email,
                'attributes' => (object) $attributes,
                'includeListIds' => [(int) $list],
                'templateId' => (int) $options['template'],
                'redirectionUrl' => $options['redirect'],
            ]));

            return;
        }

        self::check($this->client($key)->post('contacts', [
            'email' => $subscriber->email,
            'attributes' => (object) $attributes,
            'listIds' => [(int) $list],
            'updateEnabled' => true,
        ]));
    }

    private function client(string $key): PendingRequest
    {
        return Http::baseUrl('https://api.brevo.com/v3/')->withHeaders(['api-key' => $key])->acceptJson()->timeout(15);
    }

    private static function check(Response $response): void
    {
        if ($response->failed()) {
            throw new NewsletterException(Value::string($response->json('message') ?? 'HTTP '.$response->status()));
        }
    }
}
