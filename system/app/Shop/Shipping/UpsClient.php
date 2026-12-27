<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Shop\Shipping\Couriers\CourierCall;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** The sign-in of UPS's interfaces: the points and the parcels both go through it. */
final class UpsClient
{
    /** For the calls of one request; it is never stored. */
    private ?string $token = null;

    public function __construct(private readonly CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->text('ups', 'client') !== '' && $this->settings->secret('ups_secret') !== '';
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     *
     * @throws CourierException
     */
    public function post(string $path, array $body): array
    {
        $token = $this->token();

        $response = $this->call(fn (PendingRequest $http): Response => $http->withToken($token)->asJson()->post("api/{$path}", $body));
        $answer = $response->json();

        if (! is_array($answer) || ! $response->successful()) {
            $problem = is_array($answer) ? $answer['response']['errors'][0]['message'] ?? null : null;

            throw CourierCall::refused('UPS', $response, $problem);
        }

        return $answer;
    }

    /**
     * One thing comes as itself, more as a list.
     *
     * @return list<array<mixed>>
     */
    public static function many(mixed $value): array
    {
        return ! is_array($value) || $value === [] ? [] : array_values(array_filter(array_is_list($value) ? $value : [$value], is_array(...)));
    }

    private function token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $token = $this->call(fn (PendingRequest $http): Response => $http->asForm()->withBasicAuth($this->settings->text('ups', 'client'), $this->settings->secret('ups_secret'))
            ->post('security/v1/oauth/token', ['grant_type' => 'client_credentials']))->json('access_token');

        return $this->token = is_string($token) && $token !== '' ? $token : throw new CourierException('UPS: access_token');
    }

    /** @param callable(PendingRequest): Response $call */
    private function call(callable $call): Response
    {
        return CourierCall::send('UPS', $this->settings->isTest('ups') ? 'https://wwwcie.ups.com/' : 'https://onlinetools.ups.com/', fn (PendingRequest $http): Response => $call($http->acceptJson()));
    }
}
