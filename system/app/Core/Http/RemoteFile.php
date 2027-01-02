<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\System\Value;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * A file from another site (the images of an import). Only from a public
 * address: the server's own network is never reached through it (SSRF),
 * not even by a redirect or a name that points inside.
 */
final class RemoteFile
{
    public const int MAX_BYTES = 20 * 1024 * 1024;

    private const int REDIRECTS = 3;

    /** @var (\Closure(string): list<string>)|null the name server of the tests */
    private static ?\Closure $resolver = null;

    /** @param (\Closure(string): list<string>)|null $resolver */
    public static function resolveUsing(?\Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @return array{path: string, name: string}|null a temporary file, null when it cannot be had
     */
    public static function download(string $url, int $maxBytes = self::MAX_BYTES): ?array
    {
        for ($step = 0; $step <= self::REDIRECTS; $step++) {
            $target = self::check($url);

            if ($target === null) {
                return null;
            }

            [$host, $port, $ip] = $target;

            $path = (string) tempnam(sys_get_temp_dir(), 'cms-remote');

            try {
                $response = Http::timeout(20)->connectTimeout(5)->withOptions([
                    'allow_redirects' => false,
                    // To the address that was checked, not to a second answer of the name server.
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"], CURLOPT_MAXFILESIZE => $maxBytes],
                    // Straight to a file: an endless answer would fill the memory.
                    'sink' => $path,
                ])->withHeaders(['Accept' => 'image/*,*/*;q=0.5'])->get($url);
            } catch (ConnectionException) {
                @unlink($path);

                return null;
            }

            if ($response->redirect()) {
                @unlink($path);
                $location = $response->header('Location');
                $url = $location === '' ? '' : (string) self::absolute($url, $location);

                continue;
            }

            clearstatcache(true, $path);
            $size = (int) filesize($path);

            if (! $response->successful() || $size === 0 || $size > $maxBytes || (int) $response->header('Content-Length') > $maxBytes) {
                @unlink($path);

                return null;
            }

            $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));

            return ['path' => $path, 'name' => $name === '' ? 'kep' : $name];
        }

        return null;
    }

    /** @return array{string, int, string}|null host, port and the public address it goes to */
    private static function check(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $bare = trim($host, '[]');
        $ips = filter_var($bare, FILTER_VALIDATE_IP) !== false ? [$bare] : self::resolve($host);

        // Every address of the name has to be public: one inside is enough to say no.
        if ($ips === [] || array_any($ips, fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false)) {
            return null;
        }

        return [$bare, $port, $ips[0]];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record): string => Value::string($record['ip'] ?? $record['ipv6'] ?? ''), $records)));
    }

    private static function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        return str_starts_with($location, '/') ? $origin.$location : $origin.'/'.$location;
    }
}
