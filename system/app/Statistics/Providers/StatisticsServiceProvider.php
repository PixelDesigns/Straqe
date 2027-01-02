<?php

declare(strict_types=1);

namespace App\Statistics\Providers;

use App\Content\Views\PageAdditions;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Navigation\Navigation;
use App\Core\Privacy\Disclosures;
use App\Core\Settings\Settings;
use App\Core\System\MaintenanceRan;
use App\Statistics\Http\StatisticsController;
use App\Statistics\Http\VisitController;
use App\Statistics\Visits;
use App\Statistics\VisitScript;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;

/** The Statistics module (D-202): how many opened which page, counted by the site itself, without a cookie. */
class StatisticsServiceProvider extends ServiceProvider
{
    public function boot(Settings $settings, Navigation $navigation, PageAdditions $additions): void
    {
        $settings->define(Visits::CONSENT, false);
        $navigation->register('site', 'visits', 'site.visits', 'chart', 'analytics.view', 138, section: 'marketing');
        $additions->atEnd(fn (string $page, bool $isMeasured): string => $this->app->make(VisitScript::class)->markup($page, $isMeasured));
        $additions->waitsFor(fn (): array => $this->app->make(Visits::class)->waitsForConsent() ? ['statistics'] : []);
        Event::listen(MaintenanceRan::class, fn () => $this->app->make(Visits::class)->prune());
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(fn (): array => [
            Disclosures::item('own', 'visits', (string) __('disclosures.visits.name'), $this->app->make(Visits::class)->waitsForConsent() ? 'statistics' : 'interest'),
            Disclosures::item('storage', 'visits_off', 'cms_stat_off', 'action'),
        ]));
        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('visits', 'analytics.view', 10, function (): DashboardCard {
            $report = $this->app->make(Visits::class)->brief(7);

            return new DashboardCard((string) __('system.cards.visits'), 'chart', (string) Number::format($report['visits'], locale: app()->getLocale()), (string) __('system.cards.visits_note'), route('site.visits', absolute: false),
                array_map(fn (array $page): array => ['label' => $page['name'], 'value' => (string) $page['views']], $report['pages']));
        }));

        if (! $this->app->routesAreCached()) {
            Route::post(VisitController::PATH, VisitController::class)->name('visit');
            Route::middleware(['web', 'auth'])->prefix(config()->string('cms.admin_path'))->group(function (): void {
                Route::get('site/visits', [StatisticsController::class, 'show'])->middleware('can:analytics.view')->name('site.visits');
                Route::put('site/visits', [StatisticsController::class, 'update'])->middleware('can:settings.general')->name('site.visits.update');
            });
        }
    }
}
