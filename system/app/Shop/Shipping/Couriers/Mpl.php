<?php

declare(strict_types=1);

namespace App\Shop\Shipping\Couriers;

use App\Shop\Shipping\CourierSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/** The parcels of the Hungarian Post (MPL API v2): at the end of the day their list has to be closed. */
final readonly class Mpl implements ClosesDay
{
    private const string NAME = 'MPL';

    public function __construct(private CourierSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->secret('mpl_secret') !== '' && array_all(['key', 'account', 'agreement'], fn (string $field): bool => $this->settings->text('mpl', $field) !== '');
    }

    public function send(Consignment $consignment): Sent
    {
        $sender = $consignment->sender;
        $goal = $consignment->goal();
        // The kind of the point is the beginning of its id (PickupPoints): a locker, a PostaPont, a post office.
        $mode = $consignment->point === null ? 'HA' : explode('-', $consignment->point->id)[0];
        $cod = Consignment::rounded($consignment->cod, 1);
        $response = $this->call('shipments', [[
            'developer' => 'Straqe', 'webshopId' => $consignment->number, 'orderId' => $consignment->number, 'labelType' => 'A5',
            'sender' => ['agreement' => $this->settings->text('mpl', 'agreement'), 'contact' => ['name' => $sender['name'], 'email' => $sender['email'], 'phone' => $sender['phone']], 'address' => ['postCode' => $sender['zip'], 'city' => $sender['city'], 'address' => $sender['address']]],
            'item' => [[
                'weight' => ['value' => (string) $consignment->grams, 'unit' => 'g'], 'size' => $this->size($consignment),
                'services' => ['basic' => 'A_175_UZL', 'deliveryMode' => $mode, ...($cod > 0 ? ['extra' => ['K_UVT'], 'cod' => (string) Consignment::number($cod)] : [])],
            ]],
            'recipient' => [
                'contact' => ['name' => $consignment->name, 'email' => $consignment->email, 'phone' => $consignment->phone],
                'address' => ['postCode' => $goal['zip'], 'city' => $goal['city'], 'address' => $goal['address'], ...($consignment->point === null ? [] : ['parcelPickupSite' => $consignment->point->name])],
            ],
            ...($cod > 0 ? ['paymentMode' => 'UV_KP'] : []),
        ]]);
        $number = $response->json('0.trackingNumber');

        if (! $response->successful() || ! is_string($number) || $number === '') {
            throw CourierCall::refused(self::NAME, $response, $this->problem($response));
        }

        return new Sent($number, CourierCall::file($response->json('0.label')));
    }

    public function close(): string
    {
        $response = $this->call('shipments/close', ['checkList' => true, 'checkListWithPrice' => true]);

        return $response->successful() ? CourierCall::file($response->json('0.manifest')) ?? throw CourierCall::refused(self::NAME, $response, $this->problem($response)) : throw CourierCall::refused(self::NAME, $response, $this->problem($response));
    }

    /** @param array<int<0, max>|string, mixed> $body */
    private function call(string $path, array $body): Response
    {
        return CourierCall::send(self::NAME, $this->settings->isTest('mpl') ? 'https://sandbox.api.posta.hu/v2/mplapi/' : 'https://core.api.posta.hu/v2/mplapi/', fn (PendingRequest $http): Response => $http->acceptJson()
            ->withBasicAuth($this->settings->text('mpl', 'key'), $this->settings->secret('mpl_secret'))
            ->withHeaders(['X-Accounting-Code' => $this->settings->text('mpl', 'account'), 'X-Request-ID' => (string) Str::uuid()])->post($path, $body));
    }

    private function problem(Response $response): ?string
    {
        $error = $response->json('0.errors.0') ?? $response->json('errors.0') ?? $response->json('fault');
        $text = is_array($error) ? $error['text'] ?? $error['message'] ?? $error['faultstring'] ?? $error['code'] ?? null : null;

        return is_scalar($text) ? trim((string) $text) : null;
    }

    /** Its lockers have three compartments (S, M, L), by height. */
    private function size(Consignment $consignment): string
    {
        $low = min($consignment->box);

        return $low <= 10 ? 'S' : ($low <= 20 ? 'M' : 'L');
    }
}
