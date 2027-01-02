<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Core\System\Value;
use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\CourierSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** DPD Shipping (shipping.dpdgroup.com): the codes of the services come with the contract. */
final readonly class Dpd implements Courier
{
    private const string NAME = 'DPD';

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->secret('dpd_token') !== '' && array_all(['customer', 'address_id', 'unit', 'service_home'], fn (string $field): bool => $this->settings->text('dpd', $field) !== '');
    }

    public function send(Consignment $consignment): Sent
    {
        $service = $this->settings->text('dpd', $consignment->point === null ? 'service_home' : 'service_point');

        if ($service === '') {
            throw new CourierException((string) __('shop.errors.courier_dpd_point'));
        }

        [$street, $number, $rest] = Consignment::split($consignment->address);
        $house = trim("{$number} {$rest}");
        $response = CourierCall::send(self::NAME, $this->settings->isTest('dpd') ? 'https://nst-preprod.dpsin.dpdgroup.com/api/v1.1/' : 'https://shipping.dpdgroup.com/api/v1.1/',
            fn (PendingRequest $http): Response => $http->acceptJson()->withToken($this->settings->secret('dpd_token'))->post('shipments', [
                'buCode' => $this->settings->text('dpd', 'unit'), 'customerId' => $this->settings->text('dpd', 'customer'),
                'shipments' => [[
                    'numOrder' => 1, 'senderAddressId' => $this->settings->text('dpd', 'address_id'), 'reference1' => $consignment->number,
                    'receiver' => [
                        'name' => $consignment->name, ...($consignment->company === '' ? [] : ['companyName' => $consignment->company]),
                        'street' => $street, ...($house === '' ? [] : ['houseNo' => $house]), 'city' => $consignment->city, 'zipCode' => $consignment->zip, 'countryCode' => $consignment->country,
                        'contactPhone' => $consignment->phone, 'contactEmail' => $consignment->email,
                    ],
                    'parcels' => [['weight' => $consignment->kilograms(), 'reference1' => $consignment->number]],
                    'service' => ['mainServiceCode' => $service, 'additionalService' => (object) [
                        ...($consignment->point === null ? [] : ['pudoId' => $consignment->point->id]),
                        ...($consignment->cod === 0 ? [] : ['cod' => ['amount' => Consignment::number($consignment->cod), 'currency' => $consignment->currency, 'paymentType' => 'Cash', 'reference' => $consignment->number, 'split' => 'First parcel']]),
                    ]],
                    'saveMode' => 'printed', 'printFormat' => 'PDF', 'labelSize' => 'A6',
                ]],
            ]));
        $result = $response->json('shipmentResults.0');
        $result = is_array($result) ? $result : [];
        $parcel = data_get($result, 'parcelResults.0.parcelNumber') ?? data_get($result, 'shipment.parcels.0.parcelNumber') ?? $result['mpsId'] ?? null;

        if (! $response->successful() || ! is_string($parcel) || $parcel === '') {
            $problem = data_get($result, 'errors.0') ?? $response->json('errors.0');

            throw CourierCall::refused(self::NAME, $response, is_array($problem) ? trim(Value::string($problem['errorField'] ?? '').' '.Value::string($problem['errorText'] ?? $problem['errorContent'] ?? '')) : $response->json('message'));
        }

        return new Sent($parcel, CourierCall::file($result['labelFile'] ?? null));
    }
}
