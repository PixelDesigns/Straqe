<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** The MyGLS API. */
final readonly class Gls implements Courier
{
    private const string NAME = 'GLS';

    /** Each country has a MyGLS of its own. */
    private const array COUNTRIES = ['HU', 'CZ', 'HR', 'RO', 'SI', 'SK'];

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->text('gls', 'username') !== '' && ctype_digit($this->settings->text('gls', 'client')) && $this->settings->secret('gls_password') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        $sender = $consignment->sender;
        $goal = $consignment->goal();
        $country = in_array($sender['country'], self::COUNTRIES, true) ? strtolower($sender['country']) : 'hu';
        $cod = Consignment::rounded($consignment->cod, $consignment->currency === 'HUF' ? 1 : 0);
        $response = CourierCall::send(self::NAME, 'https://api.'.($this->settings->isTest('gls') ? 'test.' : '')."mygls.{$country}/ParcelService.svc/json/", fn (PendingRequest $http): Response => $http->acceptJson()->asJson()->post('PrintLabels', [
            'Username' => $this->settings->text('gls', 'username'),
            // It asks for the bytes of the hash, as numbers.
            'Password' => array_values((array) unpack('C*', hash('sha512', $this->settings->secret('gls_password'), true))),
            'WebshopEngine' => 'Straqe', 'TypeOfPrinter' => 'Connect', 'PrintPosition' => 1, 'ShowPrintDialog' => false,
            'ParcelList' => [[
                'ClientNumber' => (int) $this->settings->text('gls', 'client'), 'ClientReference' => $consignment->number, 'Count' => 1, 'Content' => $consignment->number,
                ...($cod > 0 ? ['CODAmount' => Consignment::number($cod), 'CODReference' => $consignment->number, 'CODCurrency' => $consignment->currency] : []),
                'PickupAddress' => $this->address($sender['name'], $sender['country'], $sender['zip'], $sender['city'], $sender['address'], $sender['contact'] ?: $sender['name'], $sender['phone'], $sender['email']),
                'DeliveryAddress' => $this->address($consignment->company ?: $consignment->name, $goal['country'], $goal['zip'], $goal['city'], $goal['address'], $consignment->name, $consignment->phone, $consignment->email),
                'ServiceList' => $consignment->point === null ? [] : [['Code' => 'PSD', 'PSDParameter' => ['StringValue' => $consignment->point->id]]],
            ]],
        ]));
        $problem = $response->json('PrintLabelsErrorList.0.ErrorDescription');
        $number = $response->json('PrintLabelsInfoList.0.ParcelNumber');

        if (! $response->successful() || is_string($problem) || ! is_scalar($number) || (string) $number === '') {
            throw CourierCall::refused(self::NAME, $response, $problem);
        }

        $bytes = $response->json('Labels');
        $label = is_array($bytes) ? implode('', array_map(fn (mixed $byte): string => chr(is_int($byte) ? $byte & 255 : 0), $bytes)) : (string) CourierCall::file($bytes);

        return new Sent((string) $number, str_starts_with($label, '%PDF') ? $label : null);
    }

    /** @return array<string, string> */
    private function address(string $name, string $country, string $zip, string $city, string $address, string $contact, string $phone, string $email): array
    {
        [$street, $number, $rest] = Consignment::split($address);

        return ['Name' => $name, 'Street' => $street, 'HouseNumber' => $number, 'HouseNumberInfo' => $rest, 'City' => $city, 'ZipCode' => $zip, 'CountryIsoCode' => $country, 'ContactName' => $contact, 'ContactPhone' => $phone, 'ContactEmail' => $email];
    }
}
