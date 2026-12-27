<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Content\PublicUrls;
use App\Core\Leads\LeadSources;
use App\Core\Models\User;
use App\Core\Payments\Payments;
use App\Shop\Custom\CustomData;
use App\Shop\Custom\Upload;
use App\Shop\Downloads\Downloads;
use App\Shop\Invoicing\Invoice;
use App\Shop\Invoicing\Invoices;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderEvent;
use App\Shop\Orders\OrderException;
use App\Shop\Orders\OrderLine;
use App\Shop\Orders\OrderPayments;
use App\Shop\Orders\OrderService;
use App\Shop\Shipping\Couriers\Consignment;
use App\Shop\Shipping\Couriers\Couriers;
use App\Shop\Shipping\CourierSettings;
use App\Shop\Shipping\PackageExport;
use App\Shop\Shipping\Parcel;
use App\Shop\Shipping\Parcels;
use App\Shop\Shipping\PickupPoints;
use App\Shop\Shipping\Tracking;
use App\Shop\ShopSettings;
use App\Shop\Storefront\ShopPages;
use App\Shop\Tax\Countries;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Webshop → Rendelések. Access is checked by the "can" middleware of the routes. */
final readonly class OrderController
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request, ShopSettings $shop, Couriers $couriers, Parcels $parcels): Response
    {
        $status = in_array($request->query('status'), Order::STATUSES, true) ? (string) $request->query('status') : '';
        $search = $request->string('q')->trim()->limit(100, '')->toString();

        $orders = Order::query()
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $any) => $any->where('number', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString();

        return Inertia::render('shop/Orders', [
            // The carriers of the shipping methods, for their export.
            'carriers' => array_values(array_unique(array_intersect(array_column($shop->shipping(), 'kind'), PickupPoints::CARRIERS))),
            // The posting lists that are closed at the end of the day.
            'posting' => ($closing = $couriers->closing()) === [] ? null : [
                'carriers' => array_map(fn (string $carrier): array => ['key' => $carrier, 'name' => PickupPoints::NAMES[$carrier]], $closing),
                'lists' => array_slice($parcels->lists(), 0, 5),
            ],
            'filters' => ['status' => $status, 'q' => $search],
            'statuses' => Order::STATUSES,
            'counts' => (object) Order::query()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'orders' => $orders->through(fn (Order $order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'name' => $order->name,
                'email' => $order->email,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total' => $order->price($order->total_gross, app()->getLocale()),
                'created_at' => $order->created_at->toIso8601String(),
            ]),
        ]);
    }

    /** The parcels not sent yet, in the file the carrier takes them in. */
    public function export(string $carrier, ShopSettings $shop, PackageExport $export, PickupPoints $points): StreamedResponse
    {
        abort_unless(in_array($carrier, PickupPoints::CARRIERS, true), 404);
        $keys = array_column(array_filter($shop->shipping(), fn (array $method): bool => $method['kind'] === $carrier), 'key');
        $orders = Order::query()->whereIn('shipping_key', $keys)->whereIn('status', ['new', 'processing'])->whereNull('anonymized_at')
            // Paid, or paid at the point.
            ->where(fn (Builder $query) => $query->where('payment_status', 'paid')->orWhere('payment_key', 'cod'))
            ->orderBy('created_at')->get();
        $csv = PackageExport::csv($export->rows($carrier, $orders, $points->packeta()['sender']));

        return response()->streamDownload(fn () => print ($csv), "{$carrier}-".now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Order $order, PublicUrls $urls, Invoices $invoices, Downloads $downloads, Tracking $tracking, Parcels $parcels, CourierSettings $couriers): Response
    {
        return Inertia::render('shop/Order', [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'locale' => $order->locale,
                'name' => $order->name,
                'email' => $order->email,
                'phone' => $order->phone,
                'billing' => [...$order->billing, 'country' => Countries::name($order->billing['country'] ?? '', app()->getLocale())],
                'point' => $order->point,
                'shipping' => $order->shipping === null ? null : [...$order->shipping, 'country' => Countries::name($order->shipping['country'] ?? '', app()->getLocale())],
                'tax' => $order->tax === null ? null : [...$order->tax, 'country' => Countries::name($order->tax['country'], app()->getLocale()), 'checked_at' => isset($order->tax['checked_at']) ? CarbonImmutable::createFromTimestamp($order->tax['checked_at'])->toIso8601String() : null],
                'anonymized' => $order->anonymized_at !== null,
                'shipping_name' => $order->shipping_name,
                'payment_name' => $order->payment_name,
                'note' => $order->note,
                'staff_note' => $order->staff_note,
                'tracking' => $order->tracking,
                'parcels' => $tracking->of($order),
                'coupon' => $order->coupon_code,
                'lead' => app(LeadSources::class)->of('order', $order->id),
                'total' => $order->price($order->total_gross, app()->getLocale()),
                'net' => $order->price($order->total_net, app()->getLocale()),
                'vat' => $order->price($order->total_gross - $order->total_net, app()->getLocale()),
                'created_at' => $order->created_at->toIso8601String(),
                'url' => $urls->to('/'.ShopPages::ORDER.'/'.$order->token, $order->locale),
            ],
            'lines' => $order->lines()->get()->map(fn (OrderLine $line): array => [
                'id' => $line->id,
                'kind' => $line->kind,
                'name' => $line->name,
                'variant' => $line->variant,
                'sku' => $line->sku,
                'quantity' => $line->quantity,
                'unit' => $order->price($line->unit_gross, app()->getLocale()),
                'vat' => $line->vat_name,
                'total' => ($line->sign() < 0 ? '−' : '').$order->price($line->line_gross, app()->getLocale()),
                'custom' => array_map(fn (array $given): array => [...$given, 'url' => isset($given['upload']) ? route('shop.uploads.show', $given['upload']) : null], $line->custom ?? []),
            ]),
            'downloads' => $downloads->links($order),
            'waiver_at' => $order->waiver_at?->toIso8601String(),
            'events' => $order->events()->with('user:id,name')->get()->map(fn (OrderEvent $event): array => [
                'id' => $event->id,
                'type' => $event->type,
                'value' => $event->value,
                'user' => $event->user?->name,
                'created_at' => $event->created_at->toIso8601String(),
            ]),
            'payments' => app(Payments::class)->listed(OrderPayments::TYPE, $order->id),
            'currency' => $order->currency,
            'invoices' => Invoice::query()->where('order_id', $order->id)->orderBy('id')->get()->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'kind' => $invoice->kind,
                'status' => $invoice->status,
                'number' => $invoice->number,
                'provider' => $invoice->provider,
                'error' => $invoice->error,
                'paid' => $invoice->paid_at !== null,
                'created_at' => $invoice->created_at->toIso8601String(),
            ]),
            'invoicing' => $invoices->isOn(),
            'sent' => Parcel::query()->where('order_id', $order->id)->orderBy('id')->get()->map(fn (Parcel $parcel): array => [
                'id' => $parcel->id,
                'carrier' => PickupPoints::NAMES[$parcel->carrier] ?? $parcel->carrier,
                'number' => $parcel->number,
                'cod' => $parcel->cod > 0 ? $order->price($parcel->cod, app()->getLocale()) : null,
                'test' => $parcel->is_test,
                'label' => $parcels->hasLabel($parcel),
                'created_at' => $parcel->created_at->toIso8601String(),
            ]),
            // To make one: with which carriers, how heavy, and what is due when it arrives.
            'sending' => $order->anonymized_at !== null || $order->status === 'cancelled' ? null : [
                'carriers' => array_map(fn (string $carrier): array => ['value' => $carrier, 'label' => PickupPoints::NAMES[$carrier].($couriers->isTest($carrier) ? ' ('.__('shop.parcel_test').')' : '')], $parcels->carriers($order)),
                'weight' => $parcels->grams($order),
                'due' => Consignment::due($order) > 0 ? $order->price(Consignment::due($order), app()->getLocale()) : null,
            ],
            'statuses' => Order::STATUSES,
            'paymentStatuses' => Order::PAYMENT_STATUSES,
        ]);
    }

    /** The download links work again, for the days and times of the shop. */
    public function renewDownloads(Request $request, Order $order, Downloads $downloads): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $downloads->renew($order, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.downloads_renewed')]);

        return back();
    }

    /** A file a customer uploaded for the order. */
    public function upload(Upload $upload, CustomData $custom): BinaryFileResponse
    {
        abort_unless($upload->order_id !== null && is_file($custom->path($upload)), 404);

        return response()->file($custom->path($upload), ['Content-Type' => $upload->mime, 'Content-Disposition' => 'inline; filename="'.Str::ascii($upload->name).'"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
            'payment_status' => ['required', Rule::in(Order::PAYMENT_STATUSES)],
            'tracking' => ['nullable', 'string', 'max:200'],
            'staff_note' => ['nullable', 'string', 'max:5000'],
            'notify' => ['boolean'],
        ]);
        /** @var User $user */
        $user = $request->user();

        try {
            DB::transaction(function () use ($request, $order, $user): void {
                $this->orders->setDetails($order, $request->string('tracking')->trim()->toString() ?: null, $request->string('staff_note')->trim()->toString() ?: null, $user);
                $this->orders->setPaymentStatus($order, $request->string('payment_status')->toString(), $user);
                $this->orders->setStatus($order, $request->string('status')->toString(), $user, $request->boolean('notify'));
            });
        } catch (OrderException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.order_saved')]);

        return back();
    }
}
