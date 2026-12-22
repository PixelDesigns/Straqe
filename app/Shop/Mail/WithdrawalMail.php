<?php

declare(strict_types=1);

namespace App\Shop\Mail;

use App\Core\Settings\SiteTime;
use App\Shop\Withdrawals\Withdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the customer: the statement arrived, with its content and time (a durable proof, the law asks for it). */
class WithdrawalMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $withdrawalId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('shop_public.withdrawal.mail.subject', ['number' => $this->withdrawal()->order_number]));
    }

    public function content(): Content
    {
        $withdrawal = $this->withdrawal();

        return new Content(markdown: 'shop.mail-withdrawal', with: [
            'withdrawal' => $withdrawal,
            'time' => str_replace('T', ' ', app(SiteTime::class)->toInput($withdrawal->created_at)),
            'link' => route('shop.withdrawals.index'),
        ]);
    }

    private function withdrawal(): Withdrawal
    {
        return Withdrawal::query()->findOrFail($this->withdrawalId);
    }
}
