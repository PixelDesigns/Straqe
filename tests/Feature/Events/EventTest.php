<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\System\MinutePassed;
use App\Events\EventsCard;
use App\Events\Occurrence;
use App\Events\Occurrences;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->travelTo(CarbonImmutable::parse('2026-09-01 10:00', 'Europe/Budapest'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $title, array $fields, string $type = 'event', EntryStatus $status = EntryStatus::Published): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => $status, 'published_at' => now()->subHour(), 'fields' => [...$entry->fields, ...$fields]])->save();

        return $entry->fresh();
    };
    // 18:00–20:00 in Budapest.
    $this->when = ['start' => '2026-09-15T16:00:00Z', 'end' => '2026-09-15T18:00:00Z'];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

/** @return array<mixed> the event's node of the page's structured data */
function eventSchema(string $html): array
{
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $found);

    foreach ($found[1] as $json) {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        foreach ($data['@graph'] ?? [$data] as $node) {
            if (in_array($node['@type'] ?? '', ['Event', 'EventSeries', 'ItemList'], true)) {
                return $node;
            }
        }
    }

    return [];
}

test('an event tells when and where, goes into a calendar, and Google knows it', function (): void {
    $event = ($this->make)('Őszi est; zene, <b>tánc</b>', [...$this->when, 'place' => 'Művelődési Ház', 'address' => 'Fő tér 1.', 'online' => 'https://example.com/elo', 'summary' => 'Belépés ingyenes', 'link' => ['url' => 'https://example.com/jegy', 'label' => 'Jegyek']]);
    $html = $this->get($event->path)->assertOk()->assertSee('2026. szeptember 15., kedd 18:00–20:00')->assertSee('Művelődési Ház')->assertSee('Jegyek')->assertSee('Csatlakozás online')
        ->assertDontSee('<b>tánc</b>', false)->getContent();
    $schema = eventSchema($html);
    expect($schema)->toMatchArray(['@type' => 'Event', 'startDate' => '2026-09-15T18:00:00+02:00', 'endDate' => '2026-09-15T20:00:00+02:00', 'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/MixedEventAttendanceMode'])
        ->and($html)->toContain('calendar.google.com')->toContain("/esemeny-naptar/{$event->id}.ics");

    $file = $this->get("/esemeny-naptar/{$event->id}.ics")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
    expect($file)->toContain("DTSTART:20260915T160000Z\r\n")->toContain('SUMMARY:Őszi est\; zene\, <b>tánc</b>')->toContain('LOCATION:Művelődési Ház\, Fő tér 1.');

    foreach (explode("\r\n", $file) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }

    // A draft is nobody's business.
    $draft = ($this->make)('Titkos', $this->when, status: EntryStatus::Draft);
    $this->get("/esemeny-naptar/{$draft->id}.ics")->assertNotFound();
    expect($this->get('/esemeny-naptar/osszes.ics')->assertOk()->getContent())->toContain('Őszi est')->not->toContain('Titkos');
    $this->get('/esemeny-naptar/../../.env')->assertNotFound();
});

test('a recurring event has its own dates, one of them cancelled, and moves on', function (): void {
    $event = ($this->make)('Jóga', ['start' => '2026-08-25T16:00:00Z', 'end' => '2026-08-25T17:00:00Z', 'repeat' => ['every' => 'week', 'interval' => 1, 'until' => '2026-11-03', 'skipped' => [['date' => '2026-09-08']]]]);
    $all = Occurrence::query()->where('entry_id', $event->id)->orderBy('starts_at')->get();
    expect($all)->toHaveCount(11)->and($all[2]->cancelled)->toBeTrue()
        // An hour later in UTC when the summer time ends (25 October).
        ->and($all[8]->starts_at->format('H:i'))->toBe('16:00')->and($all[9]->starts_at->format('H:i'))->toBe('17:00');
    $html = $this->get($event->path)->assertSee('2026. szeptember 1., kedd 18:00–19:00')->assertSee('További időpontok')->assertSee('<s>2026. szeptember 8., kedd 18:00–19:00</s> Elmarad', false)->getContent();
    expect(eventSchema($html)['@type'])->toBe('EventSeries')->and(eventSchema($html)['subEvent'][1]['eventStatus'])->toBe('https://schema.org/EventCancelled');

    // The cancelled one is passed over; the stored page is drawn again when one ends.
    $this->travelTo(CarbonImmutable::parse('2026-09-01 19:01', 'Europe/Budapest'));
    event(new MinutePassed);
    app()->forgetInstance(Occurrences::class);
    $this->get($event->path)->assertSee('<time datetime="2026-09-15T18:00:00+02:00">', false);

    app(EntryService::class)->delete($event, $this->developer);
    expect(Occurrence::query()->count())->toBe(0);
});

test('the program: days, tracks, speakers, over midnight, and the steps of a process', function (): void {
    $speaker = ($this->make)('Kovács Anna Réka', ['role' => 'Tervező', 'company' => 'Minta Kft.', 'about' => 'Húsz éve tervez.'], 'speaker');
    $hidden = ($this->make)('Rejtett Előadó', [], 'speaker', EntryStatus::Draft);
    $event = ($this->make)('Konferencia', ['start' => '2026-09-15T07:00:00Z', 'end' => '2026-09-16T15:00:00Z', 'moderator' => 'Nagy Béla', 'program' => [
        ['title' => 'Megnyitó', 'start' => '09:00', 'end' => '09:30', 'speakers' => [$speaker->id, $hidden->id]],
        ['title' => 'Színek', 'start' => '09:30', 'end' => '10:30', 'track' => 'Design', 'color' => '#ff0000', 'badge' => 'Workshop'],
        ['title' => 'Kódok', 'start' => '09:30', 'end' => '10:00', 'track' => 'Fejlesztés', 'color' => 'red;x:url(//a)'],
        ['title' => 'Buli', 'date' => '2026-09-16', 'start' => '23:00', 'end' => '01:00'],
    ]]);
    $html = $this->get($event->path)->assertSee('Nagy Béla')->assertSee('KR</span>', false)->assertSee('Húsz éve tervez.')->assertDontSee('Rejtett')->assertDontSee('url(//a)', false)->getContent();
    expect($html)->toContain('data-name="2026. szeptember 16., szerda"')
        // From the second moment of the day to the fourth, in the first track.
        ->toContain('--slot:#ff0000;--from:2;--to:4;--track:1;')->toContain('--from:2;--to:3;--track:2;')
        ->and(eventSchema($html)['subEvent'][3]['endDate'])->toBe('2026-09-17T01:00:00+02:00')
        ->and($this->get("/esemeny-naptar/{$event->id}/program.ics")->getContent())->toContain('DTSTART:20260916T210000Z')
        ->and(substr_count($this->get("/esemeny-naptar/{$event->id}/2.ics")->getContent(), 'BEGIN:VEVENT'))->toBe(1);
    $this->get("/esemeny-naptar/{$event->id}/9.ics")->assertNotFound();

    $steps = ($this->make)('Így dolgozunk', ['mode' => 'process', 'start' => '2026-09-15T07:00:00Z', 'program' => [['title' => 'Felmérés', 'start' => '09:00'], ['title' => 'Terv']]]);
    $html = $this->get($steps->path)->assertSee('Lépések')->assertDontSee('09:00')->assertDontSee('.ics')->getContent();
    expect(eventSchema($html))->toMatchArray(['@type' => 'ItemList', 'numberOfItems' => 2])->and(Occurrence::query()->where('entry_id', $steps->id)->exists())->toBeFalse();
});

test('the elements of the builder and the archive', function (): void {
    $past = ($this->make)('Tavaszi est', ['start' => '2026-04-10T16:00:00Z']);
    $far = ($this->make)('Karácsony', ['start' => '2026-12-24T00:00:00Z', 'all_day' => true]);
    $near = ($this->make)('Szüret', [...$this->when, 'program' => [['title' => 'Prés', 'start' => '18:00']]]);
    $page = ($this->make)('Naptár', [], 'page');
    $page->forceFill(['blocks' => [
        ['id' => 'event1', 'type' => 'event-list', 'settings' => ['list' => 'upcoming', 'layout' => 'cards', 'limit' => '3'], 'style' => []],
        ['id' => 'event2', 'type' => 'event-program', 'settings' => ['event' => $near->id, 'layout' => 'grid'], 'style' => []],
        ['id' => 'event3', 'type' => 'event-live', 'settings' => ['event' => 'next'], 'style' => []],
        ['id' => 'event4', 'type' => 'event-list', 'settings' => ['list' => 'past'], 'style' => []],
    ]])->save();
    $html = $this->get($page->path)->assertOk()->assertSee('data-layout="grid"', false)->assertSee('Következik: <a href="'.$near->path.'">Prés</a>', false)->assertSee('2026. december 24., csütörtök')->getContent();
    // Nearest first, its script once.
    expect(strpos($html, 'Szüret'))->toBeLessThan((int) strpos($html, 'Karácsony'))->and((int) strpos($html, 'Karácsony'))->toBeLessThan((int) strpos($html, 'Tavaszi est'))
        ->and(substr_count($html, "querySelectorAll('[data-cms-events]')"))->toBe(1);
    $archive = $this->get('/esemenyek')->assertOk()->getContent();
    expect(strpos($archive, 'Szüret'))->toBeLessThan((int) strpos($archive, 'Karácsony'))->and((int) strpos($archive, 'Karácsony'))->toBeLessThan((int) strpos($archive, 'Tavaszi est'));
    expect(app(EventsCard::class)->card()?->jsonSerialize())->toMatchArray(['value' => '1'])
        ->and($past->path)->toBe('/esemenyek/tavaszi-est')->and($far->type)->toBe('event');
});

test('the program goes out to a table and comes back, only for who may edit the event', function (): void {
    $speaker = ($this->make)('Kovács Anna', [], 'speaker');
    $event = ($this->make)('Konferencia', [...$this->when, 'program' => [['title' => '=1+1', 'start' => '18:00', 'speakers' => [$speaker->id]]]]);
    $url = "/admin/events/{$event->id}/program";
    $csv = $this->actingAs($this->developer)->get($url)->assertOk()->streamedContent();
    expect($csv)->toContain("'=1+1;;18:00")->toContain('"Kovács Anna"');

    $send = fn (string $text, bool $replace = true) => $this->post($url, ['file' => UploadedFile::fake()->createWithContent('program.csv', $text), 'replace' => $replace ? '1' : '0'], ['Accept' => 'application/json']);
    // Its own table changes nothing; a Hungarian Excel's file is read too.
    $send($csv)->assertOk()->assertJson(['count' => 1, 'unknown' => []]);
    expect($event->fresh()->fields['program'])->toBe([['title' => '=1+1', 'start' => '18:00', 'speakers' => [$speaker->id]]]);
    $send((string) iconv('UTF-8', 'CP1250', "Cím;Nap;Kezdete;Előadók\nŐszi zárás;2026.09.15.;9:05;kovács anna, Senki Sándor\n"), false)->assertOk()->assertJson(['count' => 1, 'unknown' => ['Senki Sándor']]);
    expect($event->fresh()->fields['program'][1])->toBe(['title' => 'Őszi zárás', 'date' => '2026-09-15', 'start' => '09:05', 'speakers' => [$speaker->id]]);

    $send("Cím;Kezdete\nEste;25:00\n")->assertUnprocessable()->assertJsonValidationErrors('file');
    $send("Valami;Más\na;b\n")->assertUnprocessable();
    $send("Cím;Online cím\nEste;javascript:alert(1)\n")->assertUnprocessable();
    expect($event->fresh()->fields['program'])->toHaveCount(2);

    $role = Role::query()->forceCreate(['key' => 'olvaso', 'name' => 'Olvasó', 'capabilities' => ['entries.event.view']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]))->get($url)->assertForbidden();
    $send($csv)->assertForbidden();
});

test('the editor knows the fields', function (): void {
    $event = ($this->make)('Konferencia', $this->when);
    $this->actingAs($this->developer)->get("/admin/content/event/{$event->id}")->assertOk();
    $this->get('/admin/content/speaker')->assertOk();
    $this->get('/admin')->assertOk();
});
