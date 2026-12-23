<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use App\Core\Settings\Settings;
use Closure;
use FTP\Connection;
use phpseclib4\Crypt\PublicKeyLoader;
use phpseclib4\Net\SFTP;
use Throwable;

/**
 * Another host over FTP, FTPS or SFTP (M14.3). The file goes up as ".part"
 * and gets its name at the end, so half a backup never looks whole; the next
 * step goes on from as much as is there already. FTP and FTPS are PHP's own,
 * SFTP is phpseclib (D-106).
 */
final readonly class FtpDestination implements Destination
{
    public const string SETTING = 'backup.ftp';

    public const string PASSWORD = 'backup.ftp_password';

    /** The private key for SFTP, instead of the password. */
    public const string KEY = 'backup.ftp_key';

    /** Plain FTP is not among them (D-132): it would send a whole database and the passwords in the clear. */
    public const array PROTOCOLS = ['sftp', 'ftps'];

    private const int TIMEOUT = 20;

    public function __construct(private Settings $settings) {}

    public function key(): string
    {
        return 'ftp';
    }

    public function isEnabled(): bool
    {
        $config = $this->config();

        return $config['enabled'] && $config['host'] !== '' && $config['username'] !== ''
            && ($this->settings->string(self::PASSWORD) !== '' || ($config['protocol'] === 'sftp' && $this->settings->string(self::KEY) !== ''));
    }

    /** @return array{enabled: bool, protocol: string, host: string, port: int, username: string, path: string, fingerprint: string} */
    public function config(): array
    {
        $stored = $this->settings->get(self::SETTING);
        $stored = is_array($stored) ? $stored : [];
        $text = fn (string $name): string => is_string($stored[$name] ?? null) ? $stored[$name] : '';
        // An old setting may still say "ftp": it is kept as it is, and refused when a copy would go.
        $protocol = in_array($stored['protocol'] ?? null, [...self::PROTOCOLS, 'ftp'], true) ? (string) $stored['protocol'] : 'sftp';

        return [
            'enabled' => ($stored['enabled'] ?? false) === true,
            'protocol' => $protocol,
            'host' => $text('host'),
            'port' => is_int($stored['port'] ?? null) ? $stored['port'] : ($protocol === 'sftp' ? 22 : 21),
            'username' => $text('username'),
            'path' => $text('path'),
            'fingerprint' => $text('fingerprint'),
        ];
    }

    public function upload(string $file, string $name, array $state, float $deadline): array
    {
        $done = $this->config()['protocol'] === 'sftp'
            ? $this->overSftp(fn (SFTP $sftp, string $folder): bool => self::putSftp($sftp, $file, $folder.$name, $deadline))
            : $this->overFtp(fn (Connection $ftp, string $folder): bool => self::putFtp($ftp, $file, $folder.$name, $deadline));

        return ['done' => $done, 'state' => []];
    }

    public function delete(string $name): void
    {
        $this->config()['protocol'] === 'sftp'
            ? $this->overSftp(function (SFTP $sftp, string $folder) use ($name): bool {
                foreach ([$name, $name.'.part'] as $file) {
                    if ($sftp->file_exists($folder.$file)) {
                        $sftp->delete($folder.$file, false);
                    }
                }

                return true;
            })
            : $this->overFtp(function (Connection $ftp, string $folder) use ($name): bool {
                foreach ([$name, $name.'.part'] as $file) {
                    @ftp_delete($ftp, $folder.$file);
                }

                return true;
            });
    }

    public function test(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'cms');
        file_put_contents($file, 'CMS');
        $name = 'cms-proba-'.bin2hex(random_bytes(4)).'.txt';

        try {
            $this->upload($file, $name, [], microtime(true) + self::TIMEOUT);
            $this->delete($name);
        } finally {
            @unlink($file);
        }
    }

    private static function putFtp(Connection $ftp, string $file, string $target, float $deadline): bool
    {
        $size = (int) filesize($file);
        $there = max(0, ftp_size($ftp, $target.'.part'));
        $handle = fopen($file, 'rb') ?: throw DestinationException::because('local');

        if ($there > $size) {
            // Not a part of this file: from the beginning.
            @ftp_delete($ftp, $target.'.part');
            $there = 0;
        }

        if ($there < $size) {
            $result = @ftp_nb_fput($ftp, $target.'.part', $handle, FTP_BINARY, $there);

            while ($result === FTP_MOREDATA) {
                if (microtime(true) >= $deadline) {
                    fclose($handle);

                    return false;
                }

                $result = @ftp_nb_continue($ftp);
            }

            if ($result !== FTP_FINISHED) {
                fclose($handle);

                throw DestinationException::because('write', (string) (error_get_last()['message'] ?? ''));
            }
        }

        fclose($handle);

        if (ftp_size($ftp, $target.'.part') !== $size || ! @ftp_rename($ftp, $target.'.part', $target)) {
            throw DestinationException::because('write', (string) (error_get_last()['message'] ?? ''));
        }

        return true;
    }

    private static function putSftp(SFTP $sftp, string $file, string $target, float $deadline): bool
    {
        $size = (int) filesize($file);
        $there = $sftp->file_exists($target.'.part') ? (int) $sftp->filesize($target.'.part') : 0;
        $there = $there > $size ? 0 : $there;
        $handle = fopen($file, 'rb') ?: throw DestinationException::because('local');
        fseek($handle, $there);
        $stopped = false;

        try {
            // Asked for the next piece until the deadline: then nothing more, and the file is closed as it is.
            $sftp->put($target.'.part', function (int $length) use ($handle, $deadline, &$stopped): ?string {
                if (microtime(true) >= $deadline) {
                    $stopped = ! feof($handle);

                    return null;
                }

                $data = fread($handle, max(1, $length));

                return $data === false || $data === '' ? null : $data;
            }, SFTP::SOURCE_CALLBACK, $there);
        } finally {
            fclose($handle);
        }

        $sftp->clearStatCache();

        if ($stopped && (int) $sftp->filesize($target.'.part') < $size) {
            return false;
        }

        if ((int) $sftp->filesize($target.'.part') !== $size) {
            throw DestinationException::because('write');
        }

        $sftp->rename($target.'.part', $target);

        return true;
    }

    /** @param  Closure(Connection, string): bool  $work */
    private function overFtp(Closure $work): bool
    {
        if (! function_exists('ftp_connect')) {
            throw DestinationException::because('missing');
        }

        $config = $this->config();

        // Only over TLS: plain FTP would send a whole database and its password in the clear (D-132).
        if ($config['protocol'] !== 'ftps') {
            throw DestinationException::because('insecure');
        }

        $ftp = @ftp_ssl_connect($config['host'], $config['port'], self::TIMEOUT);

        if ($ftp === false) {
            throw DestinationException::because('connection', $config['host'].':'.$config['port'], transient: true);
        }

        try {
            if (! @ftp_login($ftp, $config['username'], $this->settings->string(self::PASSWORD))) {
                throw DestinationException::because('denied');
            }

            ftp_pasv($ftp, true);
            $folder = '';

            foreach (array_filter(explode('/', $config['path']), fn (string $part): bool => $part !== '') as $part) {
                $folder .= ($folder === '' && str_starts_with($config['path'], '/') ? '/' : ($folder === '' ? '' : '/')).$part;
                @ftp_mkdir($ftp, $folder);
            }

            return $work($ftp, $folder === '' ? '' : $folder.'/');
        } finally {
            @ftp_close($ftp);
        }
    }

    /** @param  Closure(SFTP, string): bool  $work */
    private function overSftp(Closure $work): bool
    {
        $config = $this->config();

        try {
            $sftp = new SFTP($config['host'], $config['port'], self::TIMEOUT);
            $fingerprint = self::fingerprint((string) $sftp->getServerPublicHostKey());

            // The server's key is remembered at the first connection: another one later could be someone else.
            if ($config['fingerprint'] !== '' && ! hash_equals($config['fingerprint'], $fingerprint)) {
                throw DestinationException::because('fingerprint', $fingerprint);
            }

            $key = $this->settings->string(self::KEY);

            if (! $sftp->login($config['username'], $key !== '' ? PublicKeyLoader::loadPrivateKey($key, $this->settings->string(self::PASSWORD) ?: null) : $this->settings->string(self::PASSWORD))) {
                throw DestinationException::because('denied');
            }

            if ($config['fingerprint'] === '') {
                $this->settings->set([self::SETTING => [...$config, 'fingerprint' => $fingerprint]]);
            }

            $folder = rtrim($config['path'], '/');

            if ($folder !== '' && ! $sftp->is_dir($folder)) {
                $sftp->mkdir($folder, 0700, true);
            }

            return $work($sftp, $folder === '' ? '' : $folder.'/');
        } catch (DestinationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw DestinationException::because('connection', $exception->getMessage(), transient: true);
        }
    }

    /** "SHA256:…", as ssh shows it. */
    private static function fingerprint(string $hostKey): string
    {
        $blob = base64_decode(explode(' ', $hostKey)[1] ?? '', true) ?: $hostKey;

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', $blob, true)), '=');
    }
}
