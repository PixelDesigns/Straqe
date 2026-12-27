<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\PickupPoints;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** MyDHL API: within the EU, where a parcel needs no customs papers. */
final readonly class DhlExpress implements Courier
{
    private const string NAME = 'DHL';

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->secret('dhl_password') !== '' && $this->settings->text('dhl', 'username') !== '' && $this->settings->text('dhl', 'account') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        $sender = $consignment->sender;

        if ($consignment->cod > 0) {
            throw new CourierException((string) __('shop.errors.courier_no_cod', ['carrier' => self::NAME]));
        }

        if (! in_array($consignment->country, PickupPoints::COUNTRIES['dhl'], true) || ! in_array($sender['country'], PickupPoints::COUNTRIES['dhl'], true)) {
            throw new CourierException((string) __('shop.errors.courier_customs', ['carrier' => self::NAME]));
        }

        $response = CourierCall::send(self::NAME, 'https://express.api.dhl.com/mydhlapi/'.($this->settings->isTest('dhl') ? 'test/' : ''), fn (PendingRequest $http): Response => $http->acceptJson()
            ->withBasicAuth($this->settings->text('dhl', 'username'), $this->settings->secret('dhl_password'))->post('shipments', [
                'plannedShippingDateAndTime' => $this->day()->format('Y-m-d\TH:i:s \G\M\TP'), 'pickup' => ['isRequested' => false],
                'productCode' => $consignment->country === $sender['country'] ? 'N' : 'U',
                'accounts' => [['typeCode' => 'shipper', 'number' => $this->settings->text('dhl', 'account')]],
                'customerDetails' => [
                    'shipperDetails' => $this->party($sender['country'], $sender['zip'], $sender['city'], $sender['address'], $sender['name'], $sender['contact'] ?: $sender['name'], $sender['phone'], $sender['email']),
                    'receiverDetails' => $this->party($consignment->country, $consignment->zip, $consignment->city, $consignment->address, $consignment->company ?: $consignment->name, $consignment->name, $consignment->phone, $consignment->email),
                ],
                'content' => [
                    'packages' => [['weight' => $consignment->kilograms(), 'dimensions' => ['length' => $consignment->box['length'], 'width' => $consignment->box['width'], 'height' => $consignment->box['height']]]],
                    'isCustomsDeclarable' => false, 'description' => $consignment->number, 'incoterm' => 'DAP', 'unitOfMeasurement' => 'metric',
                    'declaredValue' => Consignment::number($consignment->value), 'declaredValueCurrency' => $consignment->currency,
                ],
                'customerReferences' => [['value' => $consignment->number, 'typeCode' => 'CU']],
                'outputImageProperties' => ['encodingFormat' => 'pdf', 'imageOptions' => [['typeCode' => 'label', 'isRequested' => true]]],
                ...($consignment->point === null ? [] : ['onDemandDelivery' => ['deliveryOption' => 'servicepoint', 'servicePointId' => $consignment->point->id]]),
            ]));
        $number = $response->json('shipmentTrackingNumber');

        if (! $response->successful() || ! is_string($number) || $number === '') {
            $more = $response->json('additionalDetails');

            throw CourierCall::refused(self::NAME, $response, trim((string) (is_string($response->json('detail')) ? $response->json('detail') : '').' '.(is_array($more) ? implode(', ', array_filter($more, is_string(...))) : '')));
        }

        $label = array_find((array) $response->json('documents'), fn (mixed $file): bool => is_array($file) && ($file['typeCode'] ?? null) === 'label');

        return new Sent($number, CourierCall::file(is_array($label) ? $label['content'] ?? null : null));
    }

    /** In an hour, or on Monday morning: it takes no time in the past or at the weekend. */
    private function day(): CarbonImmutable
    {
        $soon = CarbonImmutable::now()->addHour();

        return $soon->isWeekend() ? $soon->nextWeekday()->setTime(10, 0) : $soon;
    }

    /** @return array<string, array<string, string>> */
    private function party(string $country, string $zip, string $city, string $address, string $company, string $name, string $phone, string $email): array
    {
        // A line holds 45 characters.
        $lines = array_map(fn (string $line): string => mb_substr($line, 0, 45), explode("\n", wordwrap($address, 45)));

        return [
            'postalAddress' => ['countryCode' => $country, 'postalCode' => $zip, 'cityName' => $city, 'addressLine1' => $lines[0], ...(isset($lines[1]) ? ['addressLine2' => $lines[1]] : [])],
            'contactInformation' => ['companyName' => mb_substr($company, 0, 100), 'fullName' => mb_substr($name, 0, 255), 'phone' => $phone, ...($email === '' ? [] : ['email' => $email])],
        ];
    }
}
