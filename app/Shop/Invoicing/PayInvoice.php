<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Tells the invoicing service that an invoice was paid since it was made (cash on delivery). */
class PayInvoice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [120, 900];

    public function __construct(public string $invoiceId) {}

    public function handle(Invoices $invoices): void
    {
        $invoice = Invoice::query()->find($this->invoiceId);

        if ($invoice === null) {
            return;
        }

        try {
            $invoices->pay($invoice);
        } catch (InvoiceException $error) {
            // Never thrown on: with a synchronous queue it would break the payment that made it.
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 900);
            } else {
                $invoices->payFailed($this->invoiceId, $error->getMessage());
            }
        }
    }

    public function failed(Throwable $error): void
    {
        app(Invoices::class)->payFailed($this->invoiceId, class_basename($error));
    }
}
