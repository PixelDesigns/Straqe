<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use Illuminate\Http\Client\Response;

/**
 * Google Drive (M14.4). It asks only for the files it makes itself
 * ("drive.file"): it cannot see anything else in the person's Drive, and
 * Google does not want to review the application for it.
 */
final readonly class GoogleDriveDestination extends CloudDestination
{
    private const string SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const string FILES = 'https://www.googleapis.com/drive/v3/files';

    private const string FOLDER_TYPE = 'application/vnd.google-apps.folder';

    public function key(): string
    {
        return 'google';
    }

    public function authorizeUrl(string $redirect, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->config()['client_id'],
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            // A refresh token every time, not only at the first sign-in.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function upload(string $file, string $name, array $state, float $deadline): array
    {
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb') ?: throw DestinationException::because('local');

        try {
            if (is_string($state['session'] ?? null)) {
                $session = $state['session'];
                // How much is there really: the last step may have broken off.
                $sent = $this->received($this->send(fn (): Response => $this->http()->withHeaders(['Content-Range' => "bytes */{$size}"])->withBody('', 'application/octet-stream')->put($session)));
            } else {
                $session = $this->begin($name, $size);
                $sent = 0;
            }

            while ($sent !== null && $sent !== -1) {
                $piece = self::piece($handle, $sent);

                if ($piece === '') {
                    throw DestinationException::because('local');
                }

                $range = 'bytes '.$sent.'-'.($sent + strlen($piece) - 1).'/'.$size;
                $sent = $this->received($this->send(fn (): Response => $this->http()->withHeaders(['Content-Range' => $range])->withBody($piece, 'application/octet-stream')->put($session)));

                if ($sent !== null && $sent !== -1 && microtime(true) >= $deadline) {
                    return ['done' => false, 'state' => ['session' => $session]];
                }
            }
        } finally {
            fclose($handle);
        }

        // The session has ended (it lives for a week): from the beginning.
        return $sent === -1 ? ['done' => false, 'state' => []] : ['done' => true, 'state' => []];
    }

    public function delete(string $name): void
    {
        foreach ($this->find($name, "mimeType != '".self::FOLDER_TYPE."'") as $id) {
            $response = $this->send(fn (): Response => $this->http()->delete(self::FILES.'/'.rawurlencode($id)));

            if ($response->status() !== 404) {
                $this->ensureOk($response);
            }
        }
    }

    protected function tokenUrl(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function checkGrant(array $data): void
    {
        if (! str_contains(is_string($data['scope'] ?? null) ? $data['scope'] : '', self::SCOPE)) {
            throw DestinationException::because('scope');
        }
    }

    protected function account(): string
    {
        $email = $this->ensureOk($this->send(fn (): Response => $this->http()->get('https://www.googleapis.com/drive/v3/about', ['fields' => 'user(emailAddress)'])))->json('user.emailAddress');

        return is_string($email) ? $email : '';
    }

    protected function revoke(): void
    {
        $this->send(fn (): Response => $this->http()->asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $this->refreshToken()]));
    }

    /** @return int|null the next byte to send; null when the file is whole, -1 when the session is gone */
    private function received(Response $response): ?int
    {
        if ($response->status() === 308) {
            return preg_match('/^bytes=0-(\d+)$/', $response->header('Range'), $match) === 1 ? (int) $match[1] + 1 : 0;
        }

        if (in_array($response->status(), [404, 410], true)) {
            return -1;
        }

        $this->ensureOk($response);

        return null;
    }

    private function begin(string $name, int $size): string
    {
        $response = $this->ensureOk($this->send(fn (): Response => $this->http()
            ->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $size])
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', ['name' => $name, 'parents' => [$this->folder()]])));
        $session = $response->header('Location');

        // The token goes with every piece: only to Google.
        if (preg_match('#^https://[a-z0-9.-]+\.googleapis\.com/#', $session) !== 1) {
            throw DestinationException::because('refused');
        }

        return $session;
    }

    private function folder(): string
    {
        $host = (string) parse_url(config()->string('app.url'), PHP_URL_HOST);
        $name = "Straqe backups – {$host}";

        // The second one is the name before 0.16: an account connected then keeps its folder.
        foreach ([$name, "CMS mentések – {$host}"] as $folder) {
            $found = $this->find($folder, "mimeType = '".self::FOLDER_TYPE."'");

            if ($found !== []) {
                return $found[0];
            }
        }

        $id = $this->ensureOk($this->send(fn (): Response => $this->http()->post(self::FILES.'?fields=id', ['name' => $name, 'mimeType' => self::FOLDER_TYPE])))->json('id');

        return is_string($id) ? $id : throw DestinationException::because('refused');
    }

    /** @return list<string> the files of this name: a Drive can have more than one */
    private function find(string $name, string $and): array
    {
        $files = $this->ensureOk($this->send(fn (): Response => $this->http()->get(self::FILES, [
            'q' => "name = '".addcslashes($name, "\\'")."' and {$and} and trashed = false",
            'fields' => 'files(id)',
        ])))->json('files');

        return array_values(array_filter(is_array($files) ? array_column($files, 'id') : [], is_string(...)));
    }
}
