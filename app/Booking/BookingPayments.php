<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Payments\Bill;
use App\Core\Payments\Payment;
use App\Core\Payments\PaymentSubject;

/** Paying a booking, or its deposit, online (D-147). */
final readonly class BookingPayments implements PaymentSubject
{
    public const string TYPE = 'booking';

    public const string BACK = 'vissza';

    public function __construct(private Bookings $bookings, private BookingLetters $letters, private Links $links, private ActivityLogger $log) {}

    public function capability(): string
    {
        return 'booking.manage';
    }

    public function bill(string $id): ?Bill
    {
        $booking = Booking::query()->find($id);

        if ($booking === null || $booking->status !== 'unpaid' || $booking->paid > 0 || $booking->due < 1 || $booking->gateway === null || $booking->expires_at?->isPast()) {
            return null;
        }

        return new Bill($booking->number(), $booking->gateway, $booking->due, (string) $booking->currency, $booking->service_name, $booking->email, $booking->name, $booking->locale);
    }

    public function backUrl(string $id): string
    {
        return $this->links->of(Booking::query()->findOrFail($id), self::BACK);
    }

    public function paid(Payment $payment): ?string
    {
        return $this->bookings->paid(Booking::query()->lockForUpdate()->findOrFail($payment->subject_id), $payment->amount);
    }

    public function problem(Payment $payment, string $problem): void
    {
        $this->letters->site(Booking::query()->findOrFail($payment->subject_id), $problem);
    }

    public function refunded(Payment $payment, int $amount, bool $isAll, ?User $user): void
    {
        $booking = Booking::query()->findOrFail($payment->subject_id);
        $this->log->log('booking.refund', $booking, ['name' => $booking->number(), 'amount' => Price::format($amount, $payment->currency)], $user);
    }
}
