<?php

declare(strict_types=1);

namespace App\Events\Providers;

use App\Content\Embeds\Embeds;
use App\Content\Entries\EntryExtensions;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaFolders;
use App\Content\Views\ModulePages;
use App\Content\Views\TypeViews;
use App\Core\Dashboard\DashboardCard;
use App\Core\Dashboard\DashboardCards;
use App\Core\Http\SiteUrl;
use App\Core\Models\User;
use App\Core\Settings\SettingsChanged;
use App\Core\System\MaintenanceRan;
use App\Core\System\MinutePassed;
use App\Events\EventEmbed;
use App\Events\EventFiles;
use App\Events\EventsCard;
use App\Events\EventView;
use App\Events\Occurrences;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Events module (M16.1, docs/EVENTS.md): events with a program, speakers
 * and recurrence, and the steps of a process. It only shows them, nobody
 * signs up here.
 */
class EventsServiceProvider extends ServiceProvider
{
    /** When the cron last looked for events that ended. */
    private const string LOOKED = 'events.looked';

    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->add(dirname(__DIR__).'/Definitions');
        $this->app->singleton(Occurrences::class);
    }

    public function boot(EntryExtensions $extensions): void
    {
        $occurrences = fn (): Occurrences => $this->app->make(Occurrences::class);

        Entry::saved(function (Entry $entry) use ($occurrences): void {
            if ($entry->type === Occurrences::TYPE) {
                $occurrences()->sync($entry);
            }
        });
        Event::listen(fn (MaintenanceRan $event) => $occurrences()->extend());
        Event::listen(function (MinutePassed $event) use ($occurrences): void {
            $now = CarbonImmutable::now();
            $looked = Cache::get(self::LOOKED);
            $occurrences()->pass(is_int($looked) ? CarbonImmutable::createFromTimestamp($looked) : $now->subHour());
            Cache::forever(self::LOOKED, $now->getTimestamp());
        });
        // The same hour is another moment in another time zone.
        Event::listen(function (SettingsChanged $event) use ($occurrences): void {
            if (in_array('site.timezone', $event->keys, true)) {
                Entry::query()->where('type', Occurrences::TYPE)->lazyById(100)->each(fn (Entry $entry) => $occurrences()->sync($entry));
            }
        });

        $this->app->make(TypeViews::class)->add(Occurrences::TYPE, fn (): EventView => $this->app->make(EventView::class));
        $this->app->make(ModulePages::class)->add(EventFiles::PATH, fn (Request $request, string $rest): ?Response => $this->app->make(EventFiles::class)->show($rest));

        foreach ([EventEmbed::PROGRAM, EventEmbed::LIST, EventEmbed::LIVE] as $kind) {
            $this->app->make(Embeds::class)->add($kind, $this->app->make(EventEmbed::class, ['kind' => $kind]));
        }

        $this->callAfterResolving(DashboardCards::class, fn (DashboardCards $cards) => $cards->register('events', 'entries.event.view', 25, fn (): ?DashboardCard => $this->app->make(EventsCard::class)->card()));
        $extensions->addEditorPanel('event', fn (ContentType $type, Entry $entry, User $user): ?array => $type->key === Occurrences::TYPE && $user->can('update', $entry)
            ? ['id' => $entry->id, 'rows' => count(is_array($entry->fields['program'] ?? null) ? $entry->fields['program'] : []), 'feed' => SiteUrl::to('/'.EventFiles::PATH.'/'.EventFiles::ALL.'.ics')]
            : null);

        Route::bind('event', fn (string $id): Entry => Entry::query()->withoutGlobalScope(Entry::SAVED)->where('type', Occurrences::TYPE)->findOrFail($id));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->prefix(config()->string('cms.admin_path'))->group(base_path('routes/events.php'));
        }
    }
}
