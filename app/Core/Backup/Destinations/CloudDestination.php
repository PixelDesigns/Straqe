<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use App\Core\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Somebody's own cloud account (M14.4): signed in to once with OAuth, then
 * written with short-lived tokens got from the stored refresh token. Every
 * site has its own client ID and secret (D-106), so nothing of one site
 * opens another's.
 */
abstract readonly class CloudDestination implements Destination
{
    /** Sent in one request and held in the memory: a multiple of 256 KB (Google) and of 4 MB (Dropbox). */
    public const int PART = 8 * 1024 * 1024;

    public function __construct(protected Settings $settings) {}

    /** Where the person allows it. */
    abstract public function authorizeUrl(string $redirect, string $state): string;

    abstract protected function tokenUrl(): string;

    /** Whose account it is, as the person knows it: an e-mail address. */
    abstract protected function account(): string;

    /** Tells the service that the token is not used any more. */
    abstract protected function revoke(): void;

    public function isEnabled(): bool
    {
        return $this->config()['enabled'] && $this->isConnected();
    }

    public function isConnected(): bool
    {
        return $this->config()['client_id'] !== '' && $this->hasSecret() && $this->settings->string($this->setting('token')) !== '';
    }

    public function hasSecret(): bool
    {
        return $this->settings->string($this->setting('secret')) !== '';
    }

    /** @return array{enabled: bool, client_id: string, account: string} */
    public function config(): array
    {
        $stored = $this->settings->get($this->setting());
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => ($stored['enabled'] ?? false) === true,
            'client_id' => is_string($stored['client_id'] ?? null) ? $stored['client_id'] : '',
            'account' => is_string($stored['account'] ?? null) ? $stored['account'] : '',
        ];
    }

    /** Another client ID is another application: the account has to be connected again. */
    public function configure(bool $enabled, string $clientId, string $secret): void
    {
        $before = $this->config();
        $same = $clientId === $before['client_id'];

        if (! $same) {
            Cache::forget($this->cacheKey());
        }

        $this->settings->set([
            $this->setting() => ['enabled' => $enabled && $same, 'client_id' => $clientId, 'account' => $same ? $before['account'] : ''],
            ...($secret === '' ? [] : [$this->setting('secret') => $secret]),
            ...($same ? [] : [$this->setting('token') => '']),
        ]);
    }

    /**
     * The code of the sign-in changed for the refresh token; from then on
     * the copies go there.
     *
     * @throws DestinationException
     */
    public function connect(string $code, string $redirect): void
    {
        $data = $this->askForToken(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);

        if (! is_string($data['refresh_token'] ?? null)) {
            throw DestinationException::because('reconnect');
        }

        $this->checkGrant($data);
        $this->settings->set([$this->setting('token') => $data['refresh_token']]);
        $this->remember($data);
        $this->settings->set([$this->setting() => [...$this->config(), 'enabled' => true, 'account' => $this->account()]]);
    }

    public function disconnect(): void
    {
        if ($this->isConnected()) {
            try {
                $this->revoke();
            } catch (DestinationException) {
                // It does not answer, or the person took the right back already: forgotten here anyway.
            }
        }

        Cache::forget($this->cacheKey());
        $this->settings->set([
            $this->setting() => [...$this->config(), 'enabled' => false, 'account' => ''],
            $this->setting('token') => '',
        ]);
    }

    public function test(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'cms');
        file_put_contents($file, 'CMS');
        $name = 'cms-proba-'.bin2hex(random_bytes(4)).'.txt';

        try {
            $state = [];

            for ($i = 0; $i < 3; $i++) {
                ['done' => $done, 'state' => $state] = $this->upload($file, $name, $state, microtime(true) + 15);

                if ($done) {
                    $this->delete($name);

                    return;
                }
            }

            throw DestinationException::because('refused');
        } finally {
            @unlink($file);
        }
    }

    /** "backup.google", "backup.google_secret", "backup.google_token" */
    public function setting(string $part = ''): string
    {
        return 'backup.'.$this->key().($part === '' ? '' : '_'.$part);
    }

    /**
     * The person may leave a permission out on the way.
     *
     * @param  array<mixed>  $data
     */
    protected function checkGrant(array $data): void {}

    /** @param  resource  $handle */
    protected static function piece($handle, int $offset): string
    {
        fseek($handle, $offset);

        return (string) fread($handle, self::PART);
    }

    protected function http(): PendingRequest
    {
        return Http::withToken($this->token())->connectTimeout(15)->timeout(120)->withOptions(['allow_redirects' => false]);
    }

    /** @param  callable(): Response  $request */
    protected function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            throw DestinationException::because('connection', $exception->getMessage(), transient: true);
        }
    }

    protected function ensureOk(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $body = $response->body();

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());

            // An access token can end between two steps: the next try asks for a new one.
            throw DestinationException::because('reconnect', transient: true);
        }

        throw match (true) {
            str_contains($body, 'storageQuotaExceeded') || str_contains($body, 'insufficient_space') => DestinationException::because('full'),
            $response->status() === 429 || $response->serverError() => DestinationException::because('refused', 'HTTP '.$response->status(), transient: true),
            default => DestinationException::because('refused', self::message($response)),
        };
    }

    protected static function message(Response $response): string
    {
        $message = $response->json('error.message') ?? $response->json('error_summary') ?? $response->json('error_description');

        return is_string($message) ? $message : 'HTTP '.$response->status();
    }

    protected function refreshToken(): string
    {
        return $this->settings->string($this->setting('token'));
    }

    protected function token(): string
    {
        $stored = Cache::get($this->cacheKey());

        if (is_string($stored)) {
            return Crypt::decryptString($stored);
        }

        $data = $this->askForToken(['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken()]);

        return $this->remember($data);
    }

    private function cacheKey(): string
    {
        return 'backup.access.'.$this->key();
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<mixed>
     */
    private function askForToken(array $fields): array
    {
        $response = $this->send(fn (): Response => Http::asForm()->connectTimeout(15)->timeout(30)->post($this->tokenUrl(), [
            ...$fields, 'client_id' => $this->config()['client_id'], 'client_secret' => $this->settings->string($this->setting('secret')),
        ]));

        if (! $response->successful()) {
            throw match (true) {
                $response->json('error') === 'invalid_grant' => DestinationException::because('reconnect'),
                $response->serverError() => DestinationException::because('refused', 'HTTP '.$response->status(), transient: true),
                default => DestinationException::because('client', self::message($response)),
            };
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    /**
     * Kept until just before it ends, encrypted: the cache may be a table.
     *
     * @param  array<mixed>  $data
     */
    private function remember(array $data): string
    {
        $token = $data['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw DestinationException::because('client');
        }

        Cache::put($this->cacheKey(), Crypt::encryptString($token), max(60, (is_int($data['expires_in'] ?? null) ? $data['expires_in'] : 3600) - 300));

        return $token;
    }
}
