<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Shop\Orders\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Makes the invoice of a paid order in the background, three tries, then tells the shop. */
class IssueInvoice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [120, 900];

    public function __construct(public string $orderId) {}

    public function handle(Invoices $invoices): void
    {
        $order = Order::query()->find($this->orderId);

        if ($order === null) {
            return;
        }

        try {
            $invoices->issue($order);
        } catch (InvoiceException $error) {
            // Never thrown on: with a synchronous queue it would break the payment that made it.
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 900);
            } else {
                $invoices->failed($this->orderId, $error->getMessage());
            }
        }
    }

    public function failed(Throwable $error): void
    {
        app(Invoices::class)->failed($this->orderId, class_basename($error));
    }
}
