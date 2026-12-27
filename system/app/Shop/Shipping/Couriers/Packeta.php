<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Core\Money\Price;
use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\PickupPoints;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SimpleXMLElement;

/** Packeta's REST interface, which speaks XML. */
final readonly class Packeta implements LabelledLater
{
    private const string NAME = 'Packeta';

    public function __construct(private CourierSettings $settings, private PickupPoints $points) {}

    public function isReady(): bool
    {
        return $this->settings->secret('packeta_password') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        if ($consignment->point === null) {
            throw new CourierException((string) __('shop.errors.courier_point_only', ['carrier' => self::NAME]));
        }

        [$first, $last] = Consignment::names($consignment->name, $consignment->country);
        $result = $this->call('createPacket', ['packetAttributes' => [
            'number' => $consignment->number, 'name' => $first, 'surname' => $last, 'company' => mb_substr($consignment->company, 0, 32), 'email' => $consignment->email, 'phone' => $consignment->phone,
            'addressId' => $consignment->point->id,
            // A forint only in fives.
            'cod' => Price::decimal(Consignment::rounded($consignment->cod, $consignment->currency === 'HUF' ? 5 : 0)),
            'value' => Price::decimal($consignment->value), 'currency' => $consignment->currency, 'weight' => (string) $consignment->kilograms(), 'eshop' => $this->points->packeta()['sender'],
        ]]);
        $id = (string) $result->id;

        // "Z" and the id: written on the parcel, and what its page finds.
        return $id !== '' ? new Sent((string) $result->barcode ?: "Z{$id}", reference: $id) : throw new CourierException(self::NAME.': id');
    }

    public function label(string $reference): string
    {
        return CourierCall::file((string) $this->call('packetLabelPdf', ['packetId' => $reference, 'format' => 'A6 on A6', 'offset' => '0'])) ?? throw new CourierException(self::NAME.': PDF');
    }

    /** @param array<string, string|array<string, string>> $values */
    private function call(string $what, array $values): SimpleXMLElement
    {
        $xml = new SimpleXMLElement("<{$what}/>");
        $this->fill($xml, ['apiPassword' => $this->settings->secret('packeta_password'), ...$values]);
        $response = CourierCall::send(self::NAME, 'https://www.zasilkovna.cz/api/', fn (PendingRequest $http): Response => $http->withBody((string) $xml->asXML(), 'text/xml')->post('rest'));
        $answer = @simplexml_load_string($response->body(), options: LIBXML_NONET);

        if ($answer === false || (string) $answer->status !== 'ok') {
            // Which field is wrong, is deeper.
            $faults = $answer === false ? [] : array_map(fn (SimpleXMLElement $fault): string => "{$fault->name}: {$fault->fault}", $answer->xpath('//attributes/fault') ?: []);

            throw CourierCall::refused(self::NAME, $response, $answer === false ? null : trim("{$answer->string} ".implode(', ', $faults)));
        }

        return $answer->result;
    }

    /** @param array<string, string|array<string, string>> $values */
    private function fill(SimpleXMLElement $xml, array $values): void
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $this->fill($xml->addChild($key), $value);
            } elseif ($value !== '') {
                // Set this way it is escaped.
                $xml->{$key} = $value;
            }
        }
    }
}
