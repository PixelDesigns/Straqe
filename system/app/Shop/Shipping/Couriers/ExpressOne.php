<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\CourierSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Express One Hungary (D-160). Its own description is only for those with a
 * contract: this follows what its service answers and what others send to it.
 */
final readonly class ExpressOne implements ClosesDay
{
    private const string NAME = 'Express One';

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->text('expressone', 'company') !== '' && $this->settings->text('expressone', 'username') !== '' && $this->settings->secret('expressone_password') !== '';
    }

    public function send(Consignment $consignment): Sent
    {
        if ($consignment->country !== 'HU' || $consignment->sender['country'] !== 'HU') {
            throw new CourierException((string) __('shop.errors.courier_hungary', ['carrier' => self::NAME]));
        }

        // A forint in cash only in fives.
        $cod = Consignment::rounded($consignment->cod, $consignment->currency === 'HUF' ? 5 : 0);
        $response = $this->call('parcel/create_labels', [
            'deliveries' => [[
                'post_date' => now()->format('Y-m-d'),
                'consig' => [
                    'name' => mb_substr($consignment->company ?: $consignment->name, 0, 100), 'contact_name' => mb_substr($consignment->name, 0, 100),
                    // The customer's own address also for a point; that goes by its code.
                    'city' => $consignment->city, 'street' => $consignment->address, 'country' => $consignment->country, 'post_code' => $consignment->zip, 'phone' => $consignment->phone,
                ],
                'parcels' => ['type' => 0, 'qty' => 1, 'weight' => max(1, (int) ceil($consignment->grams / 1000))],
                'services' => [
                    'delivery_type' => $consignment->point === null ? '24H' : 'D2S',
                    ...($consignment->point === null ? [] : ['eone_shop' => $consignment->point->id]),
                    ...($cod > 0 ? ['cod' => ['amount' => Consignment::number($cod)]] : []),
                    'notification' => ['email' => $consignment->email, 'sms' => ''],
                ],
                'ref_number' => $consignment->number, 'note' => '', 'invoice_number' => '',
            ]],
            'labels' => ['data_type' => 'PDF', 'size' => 'A4', 'pdf_etiket_position' => 0],
        ]);
        $made = $response->json('response.deliveries.0');
        $number = is_array($made) ? $made['data']['parcel_numbers'][0] ?? null : null;

        if (! is_scalar($number) || (string) $number === '') {
            throw CourierCall::refused(self::NAME, $response, is_array($made) ? $made['message'] ?? null : null);
        }

        return new Sent((string) $number, CourierCall::file($response->json('response.labels.data')));
    }

    public function close(): string
    {
        $response = $this->call('parcel_list/create_list', ['date' => now()->format('Y-m-d'), 'options' => ['closing' => true]]);

        return CourierCall::file($response->json('response.pdf')) ?? throw CourierCall::refused(self::NAME, $response);
    }

    /**
     * Its pickup points, as its service lists them.
     *
     * @return array<mixed>
     *
     * @throws CourierException
     */
    public function points(): array
    {
        return (array) $this->call('eoneshop/get_list', [])->json('response');
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws CourierException
     */
    private function call(string $path, array $body): Response
    {
        $response = CourierCall::send(self::NAME, 'https://webservice.expressone.hu/', fn (PendingRequest $http): Response => $http->asJson()->acceptJson()->post("{$path}/response_format/json", [
            'auth' => ['company_id' => $this->settings->text('expressone', 'company'), 'user_name' => $this->settings->text('expressone', 'username'), 'password' => $this->settings->secret('expressone_password')],
            ...$body,
        ]));

        // It says "200 OK" to everything.
        if (! $response->successful() || $response->json('successfull') !== true) {
            throw CourierCall::refused(self::NAME, $response, $response->json('error_messages'));
        }

        return $response;
    }
}
