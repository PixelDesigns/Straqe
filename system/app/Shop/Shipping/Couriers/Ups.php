<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Core\Money\Price;
use App\Core\System\Value;
use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\PickupPoints;
use App\Shop\Shipping\UpsClient;

/** UPS Shipping API: UPS Standard within the EU. Its label is a picture. */
final readonly class Ups implements Courier
{
    private const string NAME = 'UPS';

    /** UPS Standard. */
    private const string SERVICE = '11';

    public function __construct(private CourierSettings $settings, private UpsClient $client) {}

    public function isReady(): bool
    {
        return $this->client->isReady() && $this->settings->text('ups', 'account') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        $sender = $consignment->sender;
        $point = $consignment->point;

        if ($consignment->cod > 0 && $point === null) {
            throw new CourierException((string) __('shop.errors.courier_no_cod_home', ['carrier' => self::NAME]));
        }

        if (! in_array($consignment->country, PickupPoints::COUNTRIES['ups'], true) || ! in_array($sender['country'], PickupPoints::COUNTRIES['ups'], true)) {
            throw new CourierException((string) __('shop.errors.courier_customs', ['carrier' => self::NAME]));
        }

        $from = ['Name' => mb_substr($sender['name'], 0, 35), 'AttentionName' => mb_substr($sender['contact'] ?: $sender['name'], 0, 35), 'Phone' => ['Number' => $this->phone($sender['phone'])], 'Address' => $this->address($sender['country'], $sender['zip'], $sender['city'], $sender['address'])];
        $answer = $this->client->post('shipments/v2409/ship', ['ShipmentRequest' => [
            'Request' => ['RequestOption' => 'nonvalidate'],
            'Shipment' => [
                'Description' => $consignment->number,
                'Shipper' => [...$from, 'ShipperNumber' => $this->settings->text('ups', 'account')], 'ShipFrom' => $from,
                'ShipTo' => ['Name' => mb_substr($consignment->company ?: $consignment->name, 0, 35), 'AttentionName' => mb_substr($consignment->name, 0, 35), 'Phone' => ['Number' => $this->phone($consignment->phone)], 'EMailAddress' => $consignment->email, 'Address' => $this->address($consignment->country, $consignment->zip, $consignment->city, $consignment->address)],
                'PaymentInformation' => ['ShipmentCharge' => [['Type' => '01', 'BillShipper' => ['AccountNumber' => $this->settings->text('ups', 'account')]]]],
                'Service' => ['Code' => self::SERVICE],
                'Package' => [['Packaging' => ['Code' => '02'], 'PackageWeight' => ['UnitOfMeasurement' => ['Code' => 'KGS'], 'Weight' => (string) max(0.1, round($consignment->grams / 1000, 1))]]],
                ...($point === null ? [] : [
                    // Held for the customer at the point, who is told by e-mail.
                    'ShipmentIndicationType' => [['Code' => '01']],
                    'AlternateDeliveryAddress' => ['Name' => mb_substr($point->name, 0, 35), 'AttentionName' => mb_substr($consignment->name, 0, 35), 'UPSAccessPointID' => $point->id, 'Address' => $this->address($point->country, $point->zip, $point->city, $point->address)],
                    'ShipmentServiceOptions' => [
                        'Notification' => [['NotificationCode' => '012', 'EMail' => ['EMailAddress' => $consignment->email], 'Locale' => ['Language' => 'ENG', 'Dialect' => 'GB']]],
                        ...($consignment->cod === 0 ? [] : ['AccessPointCOD' => ['CurrencyCode' => $consignment->currency, 'MonetaryValue' => Price::decimal($consignment->cod)]]),
                    ],
                ]),
            ],
            'LabelSpecification' => ['LabelImageFormat' => ['Code' => 'GIF'], 'HTTPUserAgent' => 'Mozilla/5.0'],
        ]]);
        $results = Value::array(data_get($answer, 'ShipmentResponse.ShipmentResults'));
        $package = UpsClient::many($results['PackageResults'] ?? null)[0] ?? [];
        $number = $package['TrackingNumber'] ?? $results['ShipmentIdentificationNumber'] ?? null;

        if (! is_string($number) || $number === '') {
            throw new CourierException('UPS: TrackingNumber');
        }

        return new Sent($number, CourierCall::file(data_get($package, 'ShippingLabel.GraphicImage'), 'GIF8'), 'gif');
    }

    /** At most 15 digits, without a plus. */
    private function phone(string $phone): string
    {
        return substr((string) preg_replace('/\D/', '', $phone), 0, 15);
    }

    /** @return array<string, string|list<string>> */
    private function address(string $country, string $zip, string $city, string $address): array
    {
        return ['AddressLine' => array_map(fn (string $line): string => mb_substr($line, 0, 35), array_slice(explode("\n", wordwrap($address, 35)), 0, 3)), 'City' => mb_substr($city, 0, 30), 'PostalCode' => $zip, 'CountryCode' => $country];
    }
}
