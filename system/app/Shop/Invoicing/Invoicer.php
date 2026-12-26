<?php

declare(strict_types=1);

namespace App\Shop\Invoicing;

use App\Shop\Orders\Order;

/** An invoicing service. It sends the invoice to the customer itself. */
interface Invoicer
{
    public function isReady(): bool;

    /**
     * @param  list<InvoiceLine>  $lines
     *
     * @throws InvoiceException
     */
    public function issue(Invoice $invoice, Order $order, array $lines, bool $isPaid): Issued;

    /**
     * The document made with this reference, when an earlier answer got lost.
     *
     * @throws InvoiceException
     */
    public function find(Invoice $invoice): ?Issued;

    /** @throws InvoiceException */
    public function cancel(Invoice $original, Invoice $storno, Order $order): Issued;

    /**
     * The invoice was paid since it was made. Saying it twice changes nothing.
     *
     * @throws InvoiceException
     */
    public function pay(Invoice $invoice, Order $order): void;

    /**
     * @return string the PDF
     *
     * @throws InvoiceException
     */
    public function pdf(Invoice $invoice): string;
}
