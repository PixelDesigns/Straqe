<?php

declare(strict_types=1);

namespace App\Shop\Shipping;

use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\System\Value;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderService;
use App\Shop\Shipping\Couriers\ClosesDay;
use App\Shop\Shipping\Couriers\Consignment;
use App\Shop\Shipping\Couriers\Couriers;
use App\Shop\Shipping\Couriers\LabelledLater;
use App\Shop\ShopSettings;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * The parcels of the orders, registered at the carriers with one button
 * (D-155). The labels hold names and addresses: they are outside the public
 * folder, and go after a month.
 */
final readonly class Parcels
{
    private const int KEPT_DAYS = 30;

    /** "mpl-2026-12-27-180000.pdf"; the labels have the id of their parcel. */
    private const string LIST_NAME = '/^[a-z]+-\d{4}-\d{2}-\d{2}-\d{6}\.pdf$/';

    public function __construct(private Couriers $couriers, private CourierSettings $settings, private ShopSettings $shop, private OrderService $orders, private ActivityLogger $log) {}

    /** @return list<string> the carriers this order can go with now, its own first */
    public function carriers(Order $order): array
    {
        $ready = $this->couriers->ready();

        if ($order->point !== null) {
            return array_values(array_intersect($ready, [$order->point['carrier']]));
        }

        if ($order->shipping === null) {
            return [];
        }

        $method = array_find($this->shop->shipping(), fn (array $method): bool => $method['key'] === $order->shipping_key);
        // Packeta only takes parcels to a point.
        $home = array_diff($ready, ['packeta']);

        return array_values(array_unique([...array_intersect([$method['carrier'] ?? ''], $home), ...$home]));
    }

    /** What the order weighs, or a usual parcel of the shop. */
    public function grams(Order $order): int
    {
        return Consignment::weight($order->loadMissing('lines.variantModel')) ?: $this->settings->box()['weight'];
    }

    /**
     * @param  bool  $collects  the courier collects what is due
     *
     * @throws CourierException
     */
    public function send(Order $order, string $carrier, int $grams, bool $collects, User $user): Parcel
    {
        $lock = Cache::lock("shop-parcel:{$order->id}", 90);

        try {
            /** @var Parcel */
            return $lock->block(5, function () use ($order, $carrier, $grams, $collects, $user): Parcel {
                $order->refresh();
                $courier = $this->couriers->get($carrier);

                if ($courier === null || $order->anonymized_at !== null || $order->status === 'cancelled' || ! in_array($carrier, $this->carriers($order), true)) {
                    throw new CourierException((string) __('shop.errors.courier_not_possible'));
                }

                $sender = $this->settings->sender();

                if (array_any(['name', 'phone', 'email', 'zip', 'city', 'address'], fn (string $field): bool => $sender[$field] === '')) {
                    throw new CourierException((string) __('shop.errors.courier_sender'));
                }

                $cod = $collects ? Consignment::due($order) : 0;
                $sent = $courier->send($this->consignment($order, $grams, $cod));
                $parcel = (new Parcel)->forceFill([
                    'order_id' => $order->id, 'carrier' => $carrier, 'number' => $sent->number, 'reference' => $sent->reference, 'format' => $sent->format,
                    'cod' => $cod, 'weight' => $grams, 'is_test' => $this->settings->isTest($carrier),
                ]);
                // First of all: it exists at the carrier.
                $parcel->save();

                if ($sent->label !== null) {
                    $this->keep($parcel, $sent->label);
                }

                // The customer is not sent to a parcel of a test system.
                if (! $parcel->is_test) {
                    $this->orders->addTracking($order, $sent->number, $user);
                }

                $this->log->log('order.parcel', $order, ['name' => $order->number, 'parcel' => PickupPoints::NAMES[$carrier].' '.$sent->number], $user);

                return $parcel;
            });
        } catch (LockTimeoutException $error) {
            throw new CourierException((string) __('shop.errors.invoice_busy'), previous: $error);
        }
    }

    /**
     * The label to print: the kept one, or asked for (again) where the carrier gives it.
     *
     * @throws CourierException
     */
    public function label(Parcel $parcel): string
    {
        $path = $this->path($parcel);

        if (! is_file($path)) {
            $courier = $this->couriers->get($parcel->carrier);

            if (! $courier instanceof LabelledLater || ! $courier->isReady()) {
                throw new CourierException((string) __('shop.errors.courier_label', ['carrier' => PickupPoints::NAMES[$parcel->carrier] ?? $parcel->carrier]));
            }

            $this->keep($parcel, $courier->label($parcel->reference ?? $parcel->number));
        }

        return $path;
    }

    /** It is in the folder, or the carrier gives it again. */
    public function hasLabel(Parcel $parcel): bool
    {
        return is_file($this->path($parcel)) || $this->couriers->get($parcel->carrier) instanceof LabelledLater;
    }

    /**
     * The posting list of a carrier, closed for the parcels made so far.
     *
     * @return string the name of the list
     *
     * @throws CourierException
     */
    public function close(string $carrier, User $user): string
    {
        $courier = $this->couriers->get($carrier);

        if (! $courier instanceof ClosesDay || ! $courier->isReady()) {
            throw new CourierException((string) __('shop.errors.courier_not_possible'));
        }

        $list = $courier->close();
        $name = "{$carrier}-".now()->format('Y-m-d-His').'.pdf';
        File::ensureDirectoryExists($this->folder());
        File::put($this->folder().'/'.$name, $list);
        $this->log->log('order.posting_list', null, ['name' => $name], $user);

        return $name;
    }

    /** @return list<string> the closed lists, the last first */
    public function lists(): array
    {
        $names = array_filter(array_map(basename(...), Value::strings(File::glob($this->folder().'/*-*.pdf'))), fn (string $name): bool => preg_match(self::LIST_NAME, $name) === 1);
        // By their time, whichever carrier they are of.
        usort($names, fn (string $a, string $b): int => strstr($b, '-') <=> strstr($a, '-'));

        return $names;
    }

    public function listPath(string $name): ?string
    {
        return in_array($name, $this->lists(), true) ? $this->folder().'/'.$name : null;
    }

    /** With the personal data of the order. */
    public function forget(string $orderId): void
    {
        Parcel::query()->where('order_id', $orderId)->get()->each(function (Parcel $parcel): void {
            File::delete($this->path($parcel));
            $parcel->delete();
        });
    }

    /** Every night. */
    public function purge(): void
    {
        foreach (Value::strings(File::glob($this->folder().'/*')) as $file) {
            if (filemtime($file) < now()->subDays(self::KEPT_DAYS)->getTimestamp()) {
                File::delete($file);
            }
        }
    }

    private function consignment(Order $order, int $grams, int $cod): Consignment
    {
        $to = $order->shipping ?? $order->billing;
        $box = $this->settings->box();

        return new Consignment(
            number: $order->number,
            name: $to['name'],
            // The billing address may belong to a company; another shipping address is a person's.
            company: $order->shipping === null || $order->shipping['address'] === $order->billing['address'] ? (string) ($order->billing['company'] ?? '') : '',
            phone: Consignment::phone($order),
            email: $order->email,
            country: (string) ($to['country'] ?? $this->shop->country()),
            zip: $to['zip'],
            city: $to['city'],
            address: $to['address'],
            point: $order->point === null ? null : PickupPoint::from($order->point),
            cod: $cod,
            value: $order->total_gross,
            currency: $order->currency,
            grams: $grams,
            sender: [...$this->settings->sender(), 'country' => $this->shop->country()],
            box: ['length' => $box['length'], 'width' => $box['width'], 'height' => $box['height']],
        );
    }

    private function keep(Parcel $parcel, string $label): void
    {
        File::ensureDirectoryExists($this->folder());
        File::put($this->path($parcel), $label);
    }

    private function path(Parcel $parcel): string
    {
        return $this->folder()."/{$parcel->id}.".($parcel->format === 'gif' ? 'gif' : 'pdf');
    }

    private function folder(): string
    {
        return storage_path('app/private/shop-labels');
    }
}
