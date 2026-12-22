<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use Illuminate\Http\Client\Response;

/**
 * Dropbox (M14.4). With an "App folder" application it has one folder of its
 * own (Apps/…), and sees nothing else of the person's Dropbox.
 */
final readonly class DropboxDestination extends CloudDestination
{
    private const string API = 'https://api.dropboxapi.com/2/';

    private const string CONTENT = 'https://content.dropboxapi.com/2/files/upload_session/';

    public function key(): string
    {
        return 'dropbox';
    }

    public function authorizeUrl(string $redirect, string $state): string
    {
        return 'https://www.dropbox.com/oauth2/authorize?'.http_build_query([
            'client_id' => $this->config()['client_id'],
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'token_access_type' => 'offline',
            'state' => $state,
        ]);
    }

    public function upload(string $file, string $name, array $state, float $deadline): array
    {
        $size = (int) filesize($file);
        $session = is_string($state['session'] ?? null) ? $state['session'] : $this->begin();
        $sent = is_int($state['sent'] ?? null) ? $state['sent'] : 0;
        $handle = fopen($file, 'rb') ?: throw DestinationException::because('local');

        try {
            while ($sent < $size) {
                $piece = self::piece($handle, $sent);
                $response = $this->content('append_v2', ['cursor' => ['session_id' => $session, 'offset' => $sent], 'close' => $sent + strlen($piece) >= $size], $piece);
                $sent = $response->successful() ? $sent + strlen($piece) : $this->wrongOffset($response, $size);

                if ($sent === null) {
                    return ['done' => false, 'state' => []];
                }

                if ($sent < $size && microtime(true) >= $deadline) {
                    return ['done' => false, 'state' => ['session' => $session, 'sent' => $sent]];
                }
            }
        } finally {
            fclose($handle);
        }

        $response = $this->content('finish', ['cursor' => ['session_id' => $session, 'offset' => $size], 'commit' => ['path' => '/'.$name, 'mode' => 'overwrite', 'mute' => true]], '');

        if (! $response->successful()) {
            $sent = $this->wrongOffset($response, $size);

            return ['done' => false, 'state' => $sent === null ? [] : ['session' => $session, 'sent' => $sent]];
        }

        return ['done' => true, 'state' => []];
    }

    public function delete(string $name): void
    {
        $response = $this->send(fn (): Response => $this->http()->post(self::API.'files/delete_v2', ['path' => '/'.$name]));

        if ($response->status() !== 409 || ! str_contains($response->body(), 'not_found')) {
            $this->ensureOk($response);
        }
    }

    protected function tokenUrl(): string
    {
        return 'https://api.dropboxapi.com/oauth2/token';
    }

    protected function checkGrant(array $data): void
    {
        if (is_string($data['scope'] ?? null) && ! str_contains($data['scope'], 'files.content.write')) {
            throw DestinationException::because('scope');
        }
    }

    protected function account(): string
    {
        $email = $this->ensureOk($this->send(fn (): Response => $this->http()->send('POST', self::API.'users/get_current_account')))->json('email');

        return is_string($email) ? $email : '';
    }

    protected function revoke(): void
    {
        $this->send(fn (): Response => $this->http()->send('POST', self::API.'auth/token/revoke'));
    }

    private function begin(): string
    {
        $id = $this->ensureOk($this->content('start', ['close' => false], ''))->json('session_id');

        return is_string($id) ? $id : throw DestinationException::because('refused');
    }

    /** @param  array<string, mixed>  $argument */
    private function content(string $action, array $argument, string $body): Response
    {
        // A header: json_encode writes what is not ASCII as \u…, as Dropbox wants it.
        return $this->send(fn (): Response => $this->http()->withHeaders(['Dropbox-API-Arg' => (string) json_encode($argument, JSON_UNESCAPED_SLASHES)])
            ->withBody($body, 'application/octet-stream')->post(self::CONTENT.$action));
    }

    /**
     * A piece that got there while its answer was lost: Dropbox says where it is.
     *
     * @return int|null the next byte to send, null when the session is gone
     */
    private function wrongOffset(Response $response, int $size): ?int
    {
        $error = $response->status() === 409 ? $response->json('error') : null;

        if (is_array($error)) {
            // At the append itself, or one deeper at the finish.
            $error = is_array($error['lookup_failed'] ?? null) ? $error['lookup_failed'] : $error;
            $offset = $error['correct_offset'] ?? (is_array($error['incorrect_offset'] ?? null) ? $error['incorrect_offset']['correct_offset'] ?? null : null);

            if (is_int($offset)) {
                return min($offset, $size);
            }

            if (($error['.tag'] ?? null) === 'closed') {
                return $size;
            }

            if (($error['.tag'] ?? null) === 'not_found') {
                return null;
            }
        }

        $this->ensureOk($response);

        throw DestinationException::because('refused', self::message($response));
    }
}
