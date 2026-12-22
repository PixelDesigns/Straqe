<?php

declare(strict_types=1);

use App\Shop\Customers\Customer;
use App\Shop\Mail\CustomerMail;
use App\Shop\Mail\WithdrawalMail;
use App\Shop\Withdrawals\Withdrawal;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    $this->sent = fn (): int => Mail::mailer('array')->getSymfonyTransport()->messages()->count();
});

test('a letter about something deleted since leaves the queue quietly', function (): void {
    Log::spy();
    Mail::to('vevo@example.com')->queue(new WithdrawalMail('01aaaaaaaaaaaaaaaaaaaaaaaa'));
    expect(DB::table('jobs')->count())->toBe(1);

    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(($this->sent)())->toBe(0);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === [
        'letter' => WithdrawalMail::class, 'model' => Withdrawal::class,
    ])->once();
});

test('a letter that fails for another reason stays among the failed ones', function (): void {
    // Nothing listens on this port: the mail server cannot be reached.
    config(['mail.mailers.unreachable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
    $customer = Customer::query()->forceCreate(['name' => 'Vevő', 'email' => 'vevo@example.com', 'password' => 'x', 'locale' => 'hu']);
    Mail::mailer('unreachable')->to('vevo@example.com')->queue(new CustomerMail($customer->id, 'reset', 'https://pelda.hu'));

    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--tries' => 1]);

    expect(DB::table('failed_jobs')->count())->toBe(1);
});
