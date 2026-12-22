<?php

declare(strict_types=1);

namespace App\Core\Backup\Destinations;

/**
 * AWS Signature Version 4 for S3 (M14.3), so no package is needed: Amazon,
 * Backblaze B2, Cloudflare R2, Wasabi, DigitalOcean and the others all take
 * it. Checked against the example of the AWS documentation.
 */
final readonly class S3Signer
{
    public function __construct(private string $key, private string $secret, private string $region) {}

    /**
     * The headers to send: those given, the date, the hash of the body and
     * the signature.
     *
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers  signed too; names in lower case
     * @return array<string, string>
     */
    public function sign(string $method, string $host, string $path, array $query, array $headers, string $bodyHash, int $time): array
    {
        $date = gmdate('Ymd\THis\Z', $time);
        $day = substr($date, 0, 8);
        $headers = [...$headers, 'host' => $host, 'x-amz-content-sha256' => $bodyHash, 'x-amz-date' => $date];
        ksort($headers);
        ksort($query);
        $signed = implode(';', array_keys($headers));
        $canonical = implode("\n", [
            $method,
            self::path($path),
            implode('&', array_map(fn (string $name, string $value): string => rawurlencode($name).'='.rawurlencode($value), array_keys($query), $query)),
            implode('', array_map(fn (string $name, string $value): string => $name.':'.trim($value)."\n", array_keys($headers), $headers)),
            $signed,
            $bodyHash,
        ]);
        $scope = "{$day}/{$this->region}/s3/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n{$date}\n{$scope}\n".hash('sha256', $canonical);
        $signingKey = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $this->region, hash_hmac('sha256', $day, 'AWS4'.$this->secret, true), true), true), true);
        $signature = hash_hmac('sha256', $toSign, $signingKey);
        // The host goes by itself, from the address.
        unset($headers['host']);

        return [...$headers, 'authorization' => "AWS4-HMAC-SHA256 Credential={$this->key}/{$scope},SignedHeaders={$signed},Signature={$signature}"];
    }

    /** Each part of the path encoded, the slashes kept. */
    public static function path(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
