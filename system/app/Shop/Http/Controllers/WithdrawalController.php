<?php

declare(strict_types=1);

namespace App\Shop\Http\Controllers;

use App\Core\Models\User;
use App\Shop\Withdrawals\Withdrawal;
use App\Shop\Withdrawals\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Webshop → Elállások. Access is checked by the "can" middleware of the routes. */
final readonly class WithdrawalController
{
    public function index(): Response
    {
        return Inertia::render('shop/Withdrawals', [
            'statuses' => Withdrawal::STATUSES,
            'withdrawals' => Withdrawal::query()->with('order:id,number')->orderByRaw("status = 'new' desc")->orderByDesc('created_at')->orderByDesc('id')->paginate(30)
                ->through(fn (Withdrawal $withdrawal): array => [
                    'id' => $withdrawal->id,
                    'order_number' => $withdrawal->order_number,
                    'order_id' => $withdrawal->order?->id,
                    'name' => $withdrawal->name,
                    'email' => $withdrawal->email,
                    'what' => $withdrawal->what,
                    'status' => $withdrawal->status,
                    'staff_note' => $withdrawal->staff_note,
                    'created_at' => $withdrawal->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function update(Request $request, Withdrawal $withdrawal, WithdrawalService $withdrawals): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in(Withdrawal::STATUSES)], 'staff_note' => ['nullable', 'string', 'max:5000']]);
        /** @var User $user */
        $user = $request->user();
        $withdrawals->update($withdrawal, $request->string('status')->toString(), $request->string('staff_note')->trim()->toString() ?: null, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('shop.withdrawal_saved')]);

        return back();
    }
}
