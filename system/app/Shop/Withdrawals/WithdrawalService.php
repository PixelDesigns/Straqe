<?php

declare(strict_types=1);

namespace App\Shop\Withdrawals;

use App\Content\Locales;
use App\Core\Activity\ActivityLogger;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Privacy\EmailMatch;
use App\Shop\Mail\NewWithdrawalMail;
use App\Shop\Mail\WithdrawalMail;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderEvent;
use App\Shop\ShopSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The online withdrawal (45/2014. Korm. rendelet 22. § (1a)–(1c)). Every
 * statement is kept and acknowledged at once, with its content and time;
 * whether it is in time and about what is for the shop to see.
 */
final readonly class WithdrawalService
{
    public function __construct(private ShopSettings $shop, private Locales $locales, private ActivityLogger $log) {}

    /** @param array{name: string, email: string, order_number: string, what: string} $typed */
    public function receive(array $typed): Withdrawal
    {
        // As the letters write it: "#2026-00012".
        $typed['order_number'] = ltrim($typed['order_number'], '# ');
        $withdrawal = DB::transaction(function () use ($typed): Withdrawal {
            // Silently: the page must not tell a stranger whether an order is there.
            $order = EmailMatch::on(Order::query()->where('number', $typed['order_number']), $typed['email'])->first();
            $withdrawal = (new Withdrawal)->forceFill([
                'order_id' => $order?->id, 'order_number' => $typed['order_number'], 'name' => $typed['name'], 'email' => $typed['email'],
                'what' => $typed['what'] === '' ? null : $typed['what'], 'status' => 'new', 'locale' => $this->locales->current(),
            ]);
            $withdrawal->save();

            if ($order !== null) {
                (new OrderEvent)->forceFill(['order_id' => $order->id, 'type' => 'withdrawal', 'value' => ''])->save();
            }

            return $withdrawal;
        });

        Mail::to($withdrawal->email)->locale($withdrawal->locale)->queue(new WithdrawalMail($withdrawal->id));

        if ($this->shop->notify() !== '') {
            Mail::to($this->shop->notify())->locale(app(AdminLanguage::class)->ofAddress($this->shop->notify()))->queue(new NewWithdrawalMail($withdrawal->id));
        }

        return $withdrawal;
    }

    public function update(Withdrawal $withdrawal, string $status, ?string $note, User $user): void
    {
        $changed = $withdrawal->status !== $status;
        $withdrawal->forceFill(['status' => $status, 'staff_note' => $note])->save();

        if ($changed) {
            $this->log->log('order.withdrawal', $withdrawal, ['name' => $withdrawal->order_number, 'status' => (string) __("shop.withdrawal_status.{$status}")], $user);
        }
    }
}
