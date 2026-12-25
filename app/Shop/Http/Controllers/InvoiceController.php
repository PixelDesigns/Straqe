<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Models\User;
use App\Shop\Invoicing\Invoice;
use App\Shop\Invoicing\InvoiceException;
use App\Shop\Invoicing\Invoices;
use App\Shop\Orders\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The invoices on the page of an order. Access is checked by the "can" middleware of the routes. */
final readonly class InvoiceController
{
    public function __construct(private Invoices $invoices) {}

    public function issue(Request $request, Order $order): RedirectResponse
    {
        return $this->try(fn () => $this->invoices->issue($order, $this->user($request)), __('shop.invoice_issued'));
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        return $this->try(fn () => $this->invoices->cancel($invoice, $this->user($request)), __('shop.invoice_cancelled'));
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        return $this->try(fn () => $this->invoices->pay($invoice, $this->user($request)), __('shop.invoice_paid'));
    }

    public function pdf(Invoice $invoice): Response
    {
        try {
            $pdf = $this->invoices->pdf($invoice);
        } catch (InvoiceException $error) {
            abort(502, $error->getMessage());
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $invoice->number).'.pdf"']);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    private function try(callable $task, string $done): RedirectResponse
    {
        try {
            $task();
        } catch (InvoiceException $error) {
            throw ValidationException::withMessages(['invoice' => $error->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return back();
    }
}
