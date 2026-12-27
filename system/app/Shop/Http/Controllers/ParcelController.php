<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Models\User;
use App\Shop\Orders\Order;
use App\Shop\Shipping\CourierException;
use App\Shop\Shipping\Couriers\Couriers;
use App\Shop\Shipping\Parcel;
use App\Shop\Shipping\Parcels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The parcels of an order. Access is checked by the "can" middleware of the routes. */
final readonly class ParcelController
{
    public function __construct(private Parcels $parcels) {}

    public function store(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'carrier' => ['required', Rule::in(array_keys(Couriers::ALL))],
            'weight' => ['required', 'integer', 'min:1', 'max:70000'],
            'collects' => ['required', 'boolean'],
        ], attributes: ['weight' => __('shop.fields.weight')]);

        return $this->try(fn () => $this->parcels->send($order, $request->string('carrier')->toString(), $request->integer('weight'), $request->boolean('collects'), $this->user($request)), __('shop.parcel_sent'));
    }

    public function label(Parcel $parcel): BinaryFileResponse
    {
        try {
            $path = $this->parcels->label($parcel);
        } catch (CourierException $error) {
            abort(502, $error->getMessage());
        }

        return $this->file($path, $parcel->format === 'gif' ? 'image/gif' : 'application/pdf', preg_replace('/[^A-Za-z0-9-]+/', '-', $parcel->number).'.'.$parcel->format);
    }

    public function close(Request $request): RedirectResponse
    {
        $request->validate(['carrier' => ['required', Rule::in(array_keys(Couriers::ALL))]]);

        return $this->try(fn () => $this->parcels->close($request->string('carrier')->toString(), $this->user($request)), __('shop.posting_closed'));
    }

    public function list(string $name): BinaryFileResponse
    {
        return $this->file($this->parcels->listPath($name) ?? abort(404), 'application/pdf', $name);
    }

    private function file(string $path, string $type, string $name): BinaryFileResponse
    {
        return response()->file($path, ['Content-Type' => $type, 'Content-Disposition' => 'inline; filename="'.$name.'"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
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
        } catch (CourierException $error) {
            throw ValidationException::withMessages(['parcel' => $error->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return back();
    }
}
