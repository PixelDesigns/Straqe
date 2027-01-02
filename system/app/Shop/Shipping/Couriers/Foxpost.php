<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Core\System\Value;
use App\Shop\Shipping\CourierSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** webapi.foxpost.hu */
final readonly class Foxpost implements LabelledLater
{
    private const string NAME = 'Foxpost';

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->text('foxpost', 'username') !== '' && $this->settings->secret('foxpost_password') !== '' && $this->settings->secret('foxpost_key') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->post('parcel', [[
            'recipientName' => mb_substr($consignment->name, 0, 150), 'recipientPhone' => $consignment->phone, 'recipientEmail' => $consignment->email,
            'size' => $this->size($consignment), 'cod' => (int) Consignment::number(Consignment::rounded($consignment->cod, 1)), 'refCode' => mb_substr($consignment->number, 0, 30),
            ...($consignment->point !== null ? ['destination' => $consignment->point->id]
                : ['recipientCountry' => $consignment->country, 'recipientZip' => $consignment->zip, 'recipientCity' => mb_substr($consignment->city, 0, 25), 'recipientAddress' => mb_substr($consignment->address, 0, 150)]),
        ]]));
        $parcel = $response->json('parcels.0');
        $problem = data_get($parcel, 'errors.0');
        $number = is_array($parcel) ? $parcel['clFoxId'] ?? $parcel['barcode'] ?? null : null;

        if (! $response->successful() || $response->json('valid') === false || ! is_string($number) || $number === '') {
            throw CourierCall::refused(self::NAME, $response, is_array($problem) ? Value::string($problem['field'] ?? '').' '.Value::string($problem['message'] ?? '') : $response->json('error'));
        }

        return new Sent($number);
    }

    public function label(string $reference): string
    {
        $response = $this->call(fn (PendingRequest $http): Response => $http->post('label/A6', [$reference]));

        return $response->successful() && str_starts_with($response->body(), '%PDF') ? $response->body() : throw CourierCall::refused(self::NAME, $response, $response->json('error'));
    }

    /** The smallest compartment by its height (11, 18.5, 37.5 cm and above). */
    private function size(Consignment $consignment): string
    {
        $low = min($consignment->box);

        return match (true) {
            $low <= 11 => 's',
            $low <= 18 => 'm',
            $low <= 37 => 'l',
            default => 'xl',
        };
    }

    /** @param callable(PendingRequest): Response $call */
    private function call(callable $call): Response
    {
        return CourierCall::send(self::NAME, 'https://webapi.foxpost.hu/api/', fn (PendingRequest $http): Response => $call($http
            ->withBasicAuth($this->settings->text('foxpost', 'username'), $this->settings->secret('foxpost_password'))->withHeaders(['api-key' => $this->settings->secret('foxpost_key')])));
    }
}
