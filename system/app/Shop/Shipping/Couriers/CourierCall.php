<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** What the calls to every carrier have in common. */
final readonly class CourierCall
{
    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws CourierException when no answer came: the parcel may be there
     */
    public static function send(string $carrier, string $base, callable $call): Response
    {
        try {
            return $call(Http::baseUrl($base)->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(25));
        } catch (ConnectionException $error) {
            throw new CourierException((string) __('shop.errors.courier_silent', ['carrier' => $carrier]), previous: $error);
        }
    }

    /** "GLS: what it said" */
    public static function refused(string $carrier, Response $response, mixed $said = null): CourierException
    {
        $said = is_string($said) && trim($said) !== '' ? trim(strip_tags($said)) : "HTTP {$response->status()}";

        return new CourierException(mb_substr("{$carrier}: {$said}", 0, 300));
    }

    /** The label inside an answer; null when it is not a file of that kind. */
    public static function file(mixed $encoded, string $starts = '%PDF'): ?string
    {
        if (! is_string($encoded)) {
            return null;
        }

        $file = base64_decode((string) preg_replace('/^data:[^,]*,/', '', $encoded), true);

        return is_string($file) && str_starts_with($file, $starts) ? $file : null;
    }
}
