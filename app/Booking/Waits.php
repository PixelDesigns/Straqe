<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Mail\WaitLetter;
use App\Booking\Models\Wait;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/** The waiting list of the full days: one after the other is told when something gets free. */
final readonly class Waits
{
    /** Who was told has so much time before the next one is. */
    private const int HOURS = 2;

    public function __construct(private Availability $availability, private BookingSettings $settings) {}

    public function join(Choice $choice, CarbonImmutable $day, string $name, string $email, string $locale): void
    {
        $who = ['service_id' => $choice->service->id, 'staff_id' => $choice->staffId, 'location_id' => $choice->locationId, 'day' => $day->format('Y-m-d'), 'email' => mb_strtolower($email)];

        if (! Wait::query()->where($who)->exists()) {
            (new Wait)->forceFill([...$who, 'name' => $name, 'locale' => $locale])->save();
        }
    }

    public function tick(): void
    {
        $today = now($this->settings->zone())->format('Y-m-d');
        Wait::query()->where('day', '<', $today)->delete();

        foreach (Wait::query()->orderBy('created_at')->orderBy('id')->limit(500)->get()->groupBy(fn (Wait $wait): string => $wait->service_id.$wait->day->format('Y-m-d')) as $waits) {
            if ($waits->contains(fn (Wait $wait): bool => $wait->told_at !== null && $wait->told_at > now()->subHours(self::HOURS))) {
                continue;
            }

            foreach ($waits->whereNull('told_at') as $wait) {
                $service = Models\Service::query()->where('enabled', true)->find($wait->service_id);

                if ($service !== null && $this->availability->isFree($service, $wait->location_id, $wait->staff_id, CarbonImmutable::parse($wait->day->format('Y-m-d'), $this->settings->zone()))) {
                    $wait->forceFill(['told_at' => now()])->save();
                    Mail::to($wait->email)->locale($wait->locale)->queue(new WaitLetter($wait->id));

                    break;
                }
            }
        }
    }
}
