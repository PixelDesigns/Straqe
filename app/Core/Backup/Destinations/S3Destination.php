<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

use App\Core\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * An S3-compatible store (M14.3): Amazon S3, Backblaze B2, Cloudflare R2,
 * Wasabi, DigitalOcean Spaces … A bigger file goes as a multipart upload,
 * 8 MB a part, so it stops after a part and goes on with the next one.
 */
final readonly class S3Destination implements Destination
{
    public const string SETTING = 'backup.s3';

    public const string SECRET = 'backup.s3_secret';

    /** S3 takes parts of at least 5 MB; one is in the memory at a time. */
    public const int PART = 8 * 1024 * 1024;

    public function __construct(private Settings $settings) {}

    public function key(): string
    {
        return 's3';
    }

    public function isEnabled(): bool
    {
        $config = $this->config();

        return $config['enabled'] && $config['endpoint'] !== '' && $config['bucket'] !== '' && $config['key'] !== '' && $this->settings->string(self::SECRET) !== '';
    }

    /** @return array{enabled: bool, endpoint: string, region: string, bucket: string, path: string, key: string} */
    public function config(): array
    {
        $stored = $this->settings->get(self::SETTING);
        $stored = is_array($stored) ? $stored : [];
        $text = fn (string $name): string => is_string($stored[$name] ?? null) ? $stored[$name] : '';

        return [
            'enabled' => ($stored['enabled'] ?? false) === true,
            'endpoint' => rtrim($text('endpoint'), '/'),
            'region' => $text('region') ?: 'us-east-1',
            'bucket' => $text('bucket'),
            'path' => trim($text('path'), '/'),
            'key' => $text('key'),
        ];
    }

    public function upload(string $file, string $name, array $state, float $deadline): array
    {
        $size = (int) filesize($file);
        $object = $this->object($name);

        if ($size <= self::PART) {
            $this->ensureOk($this->send('PUT', $object, body: (string) file_get_contents($file)));

            return ['done' => true, 'state' => []];
        }

        $upload = is_string($state['upload'] ?? null) ? $state['upload'] : $this->begin($object);
        /** @var list<string> $tags */
        $tags = is_array($state['tags'] ?? null) ? $state['tags'] : [];
        $parts = (int) ceil($size / self::PART);
        $handle = fopen($file, 'rb') ?: throw DestinationException::because('local');

        try {
            // At least one part a step, so it always moves on.
            do {
                $part = count($tags) + 1;
                fseek($handle, ($part - 1) * self::PART);
                $response = $this->ensureOk($this->send('PUT', $object, ['partNumber' => (string) $part, 'uploadId' => $upload], (string) fread($handle, self::PART)));
                $tags[] = $response->header('ETag');
            } while (count($tags) < $parts && microtime(true) < $deadline);
        } finally {
            fclose($handle);
        }

        if (count($tags) < $parts) {
            return ['done' => false, 'state' => ['upload' => $upload, 'tags' => $tags]];
        }

        $xml = '<CompleteMultipartUpload>';

        foreach ($tags as $index => $tag) {
            $xml .= '<Part><PartNumber>'.($index + 1).'</PartNumber><ETag>'.htmlspecialchars($tag, ENT_XML1).'</ETag></Part>';
        }

        $response = $this->ensureOk($this->send('POST', $object, ['uploadId' => $upload], $xml.'</CompleteMultipartUpload>'));

        // S3 can answer 200 and say in the body that it went wrong.
        if (str_contains($response->body(), '<Error>')) {
            throw DestinationException::because('refused', self::message($response));
        }

        return ['done' => true, 'state' => []];
    }

    public function delete(string $name): void
    {
        $response = $this->send('DELETE', $this->object($name));

        if ($response->status() !== 404) {
            $this->ensureOk($response);
        }
    }

    public function test(): void
    {
        $name = 'cms-proba-'.bin2hex(random_bytes(4)).'.txt';
        $this->ensureOk($this->send('PUT', $this->object($name), body: 'CMS'));
        $this->delete($name);
    }

    private function begin(string $object): string
    {
        $response = $this->ensureOk($this->send('POST', $object, ['uploads' => '']));

        if (preg_match('#<UploadId>([^<]+)</UploadId>#', $response->body(), $match) !== 1) {
            throw DestinationException::because('refused', $response->body());
        }

        return html_entity_decode($match[1], ENT_XML1);
    }

    private function object(string $name): string
    {
        $path = $this->config()['path'];

        return ($path === '' ? '' : $path.'/').$name;
    }

    /** @param  array<string, string>  $query */
    private function send(string $method, string $object, array $query = [], string $body = ''): Response
    {
        $config = $this->config();
        $host = (string) parse_url($config['endpoint'], PHP_URL_HOST);
        $port = parse_url($config['endpoint'], PHP_URL_PORT);

        // Amazon wants the bucket in the host; the others all take it in the path.
        if (str_ends_with($host, '.amazonaws.com')) {
            $host = $config['bucket'].'.'.$host;
            $path = '/'.$object;
        } else {
            $path = '/'.$config['bucket'].'/'.$object;
        }

        $host .= is_int($port) ? ":{$port}" : '';
        $headers = (new S3Signer($config['key'], $this->settings->string(self::SECRET), $config['region']))
            ->sign($method, $host, $path, $query, [], hash('sha256', $body), now()->getTimestamp());
        ksort($query);
        $address = 'https://'.$host.S3Signer::path($path).($query === [] ? '' : '?'.implode('&', array_map(
            fn (string $name, string $value): string => rawurlencode($name).'='.rawurlencode($value), array_keys($query), $query,
        )));

        try {
            return Http::withHeaders($headers)->withBody($body, 'application/octet-stream')->connectTimeout(15)->timeout(120)
                ->withOptions(['allow_redirects' => false])->send($method, $address);
        } catch (ConnectionException $exception) {
            throw DestinationException::because('connection', $exception->getMessage(), transient: true);
        }
    }

    private function ensureOk(Response $response): Response
    {
        return match (true) {
            $response->successful() => $response,
            in_array($response->status(), [401, 403], true) => throw DestinationException::because('denied', self::message($response)),
            $response->status() === 404 => throw DestinationException::because('bucket', self::message($response)),
            default => throw DestinationException::because('refused', self::message($response) ?: 'HTTP '.$response->status(), transient: $response->serverError() || $response->status() === 429),
        };
    }

    private static function message(Response $response): string
    {
        return preg_match('#<Message>([^<]+)</Message>#', $response->body(), $match) === 1 ? html_entity_decode($match[1], ENT_XML1) : '';
    }
}
