<?php

declare(strict_types=1);

namespace App\Booking\Providers;

use App\Booking\BookingData;
use App\Booking\BookingEmbed;
use App\Booking\BookingPages;
use App\Booking\BookingPayments;
use App\Booking\Bookings;
use App\Booking\BookingsCard;
use App\Booking\BookingSettings;
use App\Booking\Links;
use App\Booking\Models\Service;
use App\Booking\Waits;
use App\Content\Embeds\Embeds;
use App\Content\Views\ModulePage;
use App\Content\Views\ModulePages;
use App\Core\Access\CapabilityRegistry;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Navigation\Navigation;
use App\Core\Payments\Payments;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\MinutePassed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/** The Booking module (M16.2, docs/BOOKING.md). Off until it is switched on. */
class BookingServiceProvider extends ServiceProvider
{
    public const string MANAGE = 'booking.manage';

    public const string SETTINGS = 'booking.settings';

    public function boot(Settings $settings, CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        BookingSettings::define($settings);
        $capabilities->register('booking', [self::MANAGE, self::SETTINGS]);
        $navigation->section('booking', 'content', 'booking', 'calendar', 36);
        $navigation->register('content', 'bookings', 'booking.index', 'calendar', self::MANAGE, 10, section: 'booking');
        $navigation->register('content', 'booking_services', 'booking.services.index', 'list', self::SETTINGS, 20, section: 'booking');
        $navigation->register('content', 'booking_settings', 'booking.settings', 'settings', self::SETTINGS, 30, section: 'booking');

        $this->app->make(ModulePages::class)->add(Links::PATH, fn (Request $request, string $rest): ModulePage|Response|null => $this->app->make(BookingPages::class)->show($request, $rest));

        foreach (BookingEmbed::KINDS as $kind) {
            $this->app->make(Embeds::class)->add($kind, $this->app->make(BookingEmbed::class, ['kind' => $kind]));
        }

        $this->callAfterResolving(Payments::class, fn (Payments $payments) => $payments->register(BookingPayments::TYPE, fn (): BookingPayments => $this->app->make(BookingPayments::class)));
        $this->app->make(PersonalData::class)->register('bookings', fn (): BookingData => $this->app->make(BookingData::class), months: 24);
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(fn (): array => Service::query()->where('enabled', true)->where('payment', '!=', 'none')->exists()
            ? array_map(fn (string $key): array => Disclosures::item('service', 'payment', ucfirst($key), 'contract'), $this->app->make(BookingSettings::class)->gateways())
            : []));
        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('bookings', self::MANAGE, 12, fn (): DashboardCard => $this->app->make(BookingsCard::class)->card()));
        Event::listen(function (MinutePassed $event): void {
            $this->app->make(Bookings::class)->tick();
            $this->app->make(Waits::class)->tick();
        });

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/booking.php'));
        }
    }
}
