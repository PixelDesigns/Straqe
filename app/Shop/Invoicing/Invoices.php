<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Shop\Mail\InvoiceFailedMail;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderChanged;
use App\Shop\Orders\OrderService;
use App\Shop\ShopSettings;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The invoices of the orders (M15.6, D-115). Made by the service of the
 * shop, which also sends them; an order gets one, unless it was reversed.
 */
final readonly class Invoices
{
    public function __construct(private Invoicers $invoicers, private InvoicingSettings $settings, private OrderService $orders, private ShopSettings $shop, private ActivityLogger $log) {}

    public function isOn(): bool
    {
        return $this->invoicers->get($this->settings->provider())?->isReady() === true;
    }

    /** Paid, or handed to the courier with cash on delivery: the invoice is made in the queue. */
    public function changed(OrderChanged $event): void
    {
        $order = $event->order;
        $isDue = $event->what === 'payment'
            ? $order->payment_status === 'paid'
            : $order->payment_key === 'cod' && in_array($order->status, ['shipped', 'completed'], true);

        // Paid after it was cancelled: the shop decides (it got a letter), the button is there.
        if ($isDue && $order->status !== 'cancelled' && $this->isOn() && $this->current($order) === null) {
            IssueInvoice::dispatch($order->id)->afterCommit();
        }

        if ($event->what === 'payment' && $order->payment_status === 'paid') {
            $this->payLater($order);
        }
    }

    /** The invoice of the order that stands (not reversed). */
    public function current(Order $order): ?Invoice
    {
        return Invoice::query()->where('order_id', $order->id)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->first();
    }

    /** @throws InvoiceException */
    public function issue(Order $order, ?User $user = null): Invoice
    {
        $invoice = $this->alone($order, function () use ($order, $user): Invoice {
            $order->refresh();

            if (($done = $this->current($order)) !== null) {
                return $done;
            }

            $provider = $this->settings->provider();
            $invoicer = $this->invoicers->get($provider);

            if ($invoicer === null || ! $invoicer->isReady()) {
                throw new InvoiceException((string) __('shop.errors.invoicing_off'));
            }

            // One that may have been made: its number is asked for first, so there are never two.
            $invoice = Invoice::query()->where('order_id', $order->id)->where('kind', Invoice::INVOICE)->where('provider', $provider)->whereIn('status', [Invoice::PENDING, Invoice::FAILED])->latest('id')->first();
            $issued = $invoice?->status === Invoice::PENDING ? $invoicer->find($invoice) : null;
            $isNew = $issued === null;
            $invoice ??= $this->start($order, $provider, Invoice::INVOICE);

            try {
                $issued ??= $invoicer->issue($invoice, $order, InvoiceLine::of($order), $order->payment_status === 'paid');
            } catch (InvoiceException $error) {
                $invoice->forceFill(['status' => $error->isUncertain ? Invoice::PENDING : Invoice::FAILED, 'error' => mb_substr($error->getMessage(), 0, 300)])->save();

                throw $error;
            }

            // One found again was made before: whether as a paid one, is not known.
            $invoice->forceFill(['status' => Invoice::ISSUED, 'number' => $issued->number, 'provider_id' => $issued->providerId, 'error' => null, 'paid_at' => $isNew && $order->payment_status === 'paid' ? now() : null])->save();
            $this->orders->note($order, 'invoice', $issued->number, $user);
            $this->log->log('order.invoice', $order, ['name' => $order->number, 'invoice' => $issued->number], $user);

            return $invoice;
        });

        // Not under the lock: without a queue it runs at once, and waits for it.
        if ($order->payment_status === 'paid') {
            $this->payLater($order);
        }

        return $invoice;
    }

    /**
     * The provider is told that the order's invoice is paid.
     *
     * @throws InvoiceException
     */
    public function pay(Invoice $invoice, ?User $user = null): void
    {
        $order = $invoice->order()->firstOrFail();

        $this->alone($order, function () use ($invoice, $order, $user): void {
            $invoice->refresh();
            $order->refresh();
            $invoicer = $this->invoicers->get($invoice->provider);

            // Paid back or reversed meanwhile: nothing to say.
            if ($invoice->kind !== Invoice::INVOICE || $invoice->status !== Invoice::ISSUED || $invoice->paid_at !== null || $order->payment_status !== 'paid') {
                return;
            }

            if ($invoicer === null || ! $invoicer->isReady()) {
                throw new InvoiceException((string) __('shop.errors.invoicing_off'));
            }

            $invoicer->pay($invoice, $order);
            $invoice->forceFill(['paid_at' => now()])->save();
            $this->orders->note($order, 'invoice_paid', (string) $invoice->number, $user);
        });
    }

    /** The queue gave up: it is on the order's page, with a button to try again. */
    public function payFailed(string $invoiceId, string $error): void
    {
        $invoice = Invoice::query()->with('order')->find($invoiceId);

        if ($invoice !== null && $invoice->paid_at === null) {
            $this->orders->note($invoice->order, 'invoice_unpaid', mb_substr($error, 0, 200), null);
        }
    }

    /**
     * A storno invoice for it; the order is not touched.
     *
     * @throws InvoiceException
     */
    public function cancel(Invoice $invoice, User $user): Invoice
    {
        $order = $invoice->order()->firstOrFail();

        return $this->alone($order, function () use ($invoice, $order, $user): Invoice {
            $invoice->refresh();
            $invoicer = $this->invoicers->get($invoice->provider);

            if ($invoice->kind !== Invoice::INVOICE || $invoice->status !== Invoice::ISSUED || $invoicer === null) {
                throw new InvoiceException((string) __('shop.errors.invoice_not_cancellable'));
            }

            $storno = Invoice::query()->where('cancels_id', $invoice->id)->whereIn('status', [Invoice::PENDING, Invoice::FAILED])->first();
            // The answer to the last try was lost: it may have been made.
            $issued = $storno?->status === Invoice::PENDING ? $invoicer->find($storno) : null;
            $storno ??= $this->start($order, $invoice->provider, Invoice::STORNO, $invoice->id);

            try {
                $issued ??= $invoicer->cancel($invoice, $storno, $order);
            } catch (InvoiceException $error) {
                $storno->forceFill(['status' => $error->isUncertain ? Invoice::PENDING : Invoice::FAILED, 'error' => mb_substr($error->getMessage(), 0, 300)])->save();

                throw $error;
            }

            $storno->forceFill(['status' => Invoice::ISSUED, 'number' => $issued->number, 'provider_id' => $issued->providerId, 'error' => null])->save();
            $invoice->forceFill(['status' => Invoice::CANCELLED])->save();
            $this->orders->note($order, 'storno', "{$invoice->number} → {$issued->number}", $user);
            $this->log->log('order.storno', $order, ['name' => $order->number, 'invoice' => $issued->number], $user);

            return $storno;
        });
    }

    /** @throws InvoiceException */
    public function pdf(Invoice $invoice): string
    {
        $invoicer = $this->invoicers->get($invoice->provider);

        if ($invoicer === null || ! $invoice->isMade()) {
            throw new InvoiceException('pdf');
        }

        return $invoicer->pdf($invoice);
    }

    /** The queue gave up: the shop has to make it by hand. */
    public function failed(string $orderId, string $error): void
    {
        $order = Order::query()->find($orderId);

        if ($order === null || $this->current($order) !== null) {
            return;
        }

        $this->orders->note($order, 'invoice_failed', mb_substr($error, 0, 200), null);

        if ($this->shop->notify() !== '') {
            Mail::to($this->shop->notify())->locale(app(AdminLanguage::class)->ofAddress($this->shop->notify()))->queue(new InvoiceFailedMail($order->id, $error));
        }
    }

    private function payLater(Order $order): void
    {
        $invoice = $this->current($order);

        if ($invoice !== null && $invoice->paid_at === null) {
            PayInvoice::dispatch($invoice->id)->afterCommit();
        }
    }

    private function start(Order $order, string $provider, string $kind, ?string $cancels = null): Invoice
    {
        $invoice = (new Invoice)->forceFill([
            'order_id' => $order->id, 'provider' => $provider, 'kind' => $kind, 'status' => Invoice::PENDING, 'cancels_id' => $cancels,
            'ref' => "{$order->number}-".Str::upper(Str::random(8)),
        ]);
        $invoice->save();

        return $invoice;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $task
     * @return T
     *
     * @throws InvoiceException
     */
    private function alone(Order $order, callable $task): mixed
    {
        try {
            return Cache::lock("shop-invoice:{$order->id}", 120)->block(20, $task(...));
        } catch (LockTimeoutException $error) {
            throw new InvoiceException((string) __('shop.errors.invoice_busy'), previous: $error);
        }
    }
}
