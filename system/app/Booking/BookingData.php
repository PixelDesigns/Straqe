<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Booking\Models\Wait;
use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use App\Core\System\Value;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/** The bookings and the waiting list in the privacy tools. */
final readonly class BookingData implements PersonalDataSource
{
    public function __construct(private Bookings $bookings, private Words $words) {}

    public function label(): string
    {
        return (string) __('booking.privacy');
    }

    public function find(string $email): array
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            return [];
        }

        return [
            ...array_values(EmailMatch::on(Booking::query()->with(['staff', 'location']), $email)->latest()->get()->map(fn (Booking $one): array => [
                'id' => $one->id,
                'title' => $one->service_name,
                'date' => $one->created_at->format('Y-m-d H:i'),
                'fields' => [...$this->words->details($one), ...array_filter([(string) __('booking_public.fields.name') => $one->name, (string) __('booking_public.fields.email') => $one->email, (string) __('booking_public.fields.phone') => $one->phone, (string) __('booking_public.fields.note') => (string) $one->note, (string) __('booking.admin_note') => (string) $one->admin_note])],
                'files' => [],
            ])->all()),
            ...array_values(EmailMatch::on(Wait::query(), $email)->latest()->get()->map(fn (Wait $one): array => [
                'id' => $one->id,
                'title' => (string) __('booking.wait'),
                'date' => $one->created_at->format('Y-m-d H:i'),
                'fields' => [(string) __('booking_public.fields.name') => $one->name, (string) __('booking_public.fields.email') => $one->email, (string) __('booking_public.fields.day') => $one->day->format('Y-m-d')],
                'files' => [],
            ])->all()),
        ];
    }

    public function erase(string $email): int
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? 0 : $this->delete(EmailMatch::on(Booking::query(), $email)) + Value::int(EmailMatch::on(Wait::query(), $email)->delete());
    }

    /** What is still to come stays, however long ago it was made. */
    public function purge(CarbonInterface $before): int
    {
        return $this->delete(Booking::query()->where('created_at', '<', $before)->where(fn ($some) => $some->whereNull('ends_at')->orWhere('ends_at', '<', $before)));
    }

    /** @param Builder<Booking> $bookings */
    private function delete($bookings): int
    {
        $count = 0;
        $bookings->select('id')->chunkById(200, function ($some) use (&$count): void {
            $count += $this->bookings->delete(array_values($some->map(fn (Booking $one): string => $one->id)->all()));
        });

        return $count;
    }
}
