<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Shop\Customers\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Vevők: the accounts, to look at. Access is checked by the "can" middleware of the route. */
final readonly class CustomerController
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->limit(100, '')->toString();

        return Inertia::render('shop/Customers', [
            'filters' => ['q' => $search],
            'customers' => Customer::query()->withCount('orders')
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $query->where(fn (Builder $any) => $any->where('name', 'like', $like)->orWhere('email', 'like', $like));
                })
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString()
                ->through(fn (Customer $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'verified' => $customer->email_verified_at !== null,
                    'orders' => $customer->orders_count,
                    'created_at' => $customer->created_at->toIso8601String(),
                    // What they asked for at the registration, and what became of it.
                    'choices' => array_values(array_map(fn (array $choice): array => ['text' => $choice['text'], 'result' => $choice['result'] ?? ''], $customer->choices ?? [])),
                    'last_login_at' => $customer->last_login_at?->toIso8601String(),
                ]),
        ]);
    }
}
