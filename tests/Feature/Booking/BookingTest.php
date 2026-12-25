<?php

declare(strict_types=1);

use App\Booking\BookingException;
use App\Booking\BookingFeed;
use App\Booking\Bookings;
use App\Booking\BookingsCard;
use App\Booking\Choice;
use App\Booking\Links;
use App\Booking\Mail\CustomerLetter;
use App\Booking\Mail\PortalLetter;
use App\Booking\Mail\SiteLetter;
use App\Booking\Mail\WaitLetter;
use App\Booking\Models\Booking;
use App\Booking\Models\DayOff;
use App\Booking\Models\Location;
use App\Booking\Models\Service;
use App\Booking\Models\Session;
use App\Booking\Models\Staff;
use App\Booking\Models\Wait;
use App\Booking\Slots;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Core\System\MinutePassed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    // Tuesday.
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00', 'Europe/Budapest'));
    app(Settings::class)->set(['mail.from_address' => 'bolt@example.com', 'site.timezone' => 'Europe/Budapest']);
    $this->service = function (array $with = []): Service {
        $service = new Service;
        $service->forceFill(['names' => ['hu' => 'Hajvágás'], 'step' => 30, ...$with])->save();

        return $service->refresh();
    };
    $this->at = fn (string $time): CarbonImmutable => CarbonImmutable::parse($time, 'Europe/Budapest');
    $this->person = ['name' => 'Kiss Éva', 'email' => 'Eva@example.com', 'phone' => '', 'note' => ''];
    $this->book = fn (Service $service, string $time, array $more = [], array $person = []): Booking => app(Bookings::class)->book(new Choice(...['service' => $service, 'start' => ($this->at)($time), ...$more]), [...$this->person, ...$person], 'hu', null);
    $this->times = fn (Service $service, string $day, ?string $staff = null, int $units = 1, ?string $place = null): array => array_map(fn ($offer): string => $offer->start->format('H:i'), array_merge([], ...array_values(app(Slots::class)->between($service, $place, $staff, ($this->at)($day), 1, $units))));
    $this->send = fn (array $query, array $input, array $headers = []) => $this->post('/foglalas?'.http_build_query($query), ['name' => 'Kiss Éva', 'email' => 'eva@example.com', ...$input], ['Sec-Fetch-Site' => 'same-origin', ...$headers]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('services of any length go into the gaps, with their breaks', function (): void {
    app(Settings::class)->set(['booking.hours' => ['wed' => [['09:00', '12:00'], ['13:00', '15:00']]]]);
    $long = ($this->service)(['minutes' => 120]);
    $short = ($this->service)(['minutes' => 45, 'buffer_after' => 10]);
    expect(($this->times)($long, '2026-09-02'))->toBe(['09:00', '09:30', '10:00', '13:00'])
        ->and(($this->times)($long, '2026-09-03'))->toBe([]);
    ($this->book)($short, '2026-09-02 09:00');
    // Taken until 9:55 with the break: the next one starts right there, not on a grid.
    expect(($this->times)($long, '2026-09-02'))->toBe(['09:55', '13:00'])
        ->and(($this->times)($short, '2026-09-02'))->toBe(['09:55', '10:25', '10:55', '13:00', '13:30', '14:00']);
    // Fixed bands stay where they are.
    $fixed = ($this->service)(['minutes' => 60, 'step' => null]);
    expect(($this->times)($fixed, '2026-09-02'))->toBe(['10:00', '11:00', '13:00', '14:00']);
    // Only in its own hours.
    $morning = ($this->service)(['minutes' => 60, 'step' => 60, 'hours' => ['wed' => [['11:00', '14:00']]]]);
    expect(($this->times)($morning, '2026-09-02'))->toBe(['11:00', '13:00']);
});

test('people, places, days off, notice, and the changing of the clock', function (): void {
    $buda = tap(new Location)->forceFill(['name' => 'Buda', 'hours' => ['wed' => [['10:00', '14:00']]]]);
    $buda->save();
    $anna = tap(new Staff)->forceFill(['name' => 'Anna']);
    $anna->save();
    $bela = tap(new Staff)->forceFill(['name' => 'Béla', 'hours' => ['wed' => [['12:00', '16:00']]], 'locations' => [$buda->id]]);
    $bela->save();
    $service = ($this->service)(['minutes' => 60, 'step' => 60]);
    expect(($this->times)($service, '2026-09-02', $bela->id, place: $buda->id))->toBe(['12:00', '13:00'])
        ->and(($this->times)($service, '2026-09-02', place: $buda->id))->toBe(['10:00', '11:00', '12:00', '13:00']);

    // Anybody: the second one at the same time gets the other person, the third one nobody.
    $first = ($this->book)($service, '2026-09-02 12:00', ['locationId' => $buda->id]);
    $second = ($this->book)($service, '2026-09-02 12:00', ['locationId' => $buda->id]);
    expect([$first->staff_id, $second->staff_id])->toContain($anna->id, $bela->id)
        ->and(fn () => ($this->book)($service, '2026-09-02 12:00', ['locationId' => $buda->id]))->toThrow(BookingException::class);

    tap(new DayOff)->forceFill(['first' => '2026-09-09', 'last' => '2026-09-10', 'staff_id' => $anna->id, 'name' => 'Szabadság'])->save();
    expect(($this->times)($service, '2026-09-09', $anna->id))->toBe([])->and(($this->times)($service, '2026-09-09', place: $buda->id))->toBe(['12:00', '13:00']);
    // Two hours of notice: today from ten.
    expect(($this->times)($service, '2026-09-01', $anna->id)[0])->toBe('10:00')
        ->and(($this->times)($service, '2026-08-31', $anna->id))->toBe([])
        ->and(($this->times)(($this->service)(['horizon_days' => 5]), '2026-09-07', $anna->id))->toBe([]);

    // Every week at ten by the clock, also after it is changed (25 October).
    $weekly = ($this->service)(['minutes' => 60, 'weeks_max' => 4]);
    $this->travelTo(CarbonImmutable::parse('2026-10-12 08:00', 'Europe/Budapest'));
    $booking = ($this->book)($weekly, '2026-10-14 10:00', ['staffId' => $anna->id, 'weeks' => 3]);
    expect(app(Bookings::class)->together($booking)->map(fn (Booking $one): string => (string) $one->starts_at?->setTimezone('Europe/Budapest')->format('m-d H:i'))->all())->toBe(['10-14 10:00', '10-21 10:00', '10-28 10:00']);
});

test('a customer books step by step, calls it off, and moves it', function (): void {
    $service = ($this->service)(['minutes' => 60, 'price' => 120000000]);
    $other = ($this->service)(['names' => ['hu' => 'Festés <b>']]);
    $this->get('/foglalas')->assertOk()->assertSee('Hajvágás')->assertSee('Festés &lt;b&gt;', false)->assertSee('1 óra · 12')->assertHeader('Cache-Control', 'no-store, private');
    $this->get("/foglalas?service={$service->id}")->assertSee('Mikor?')->assertSee('day=2026-09-02', false)->assertDontSee('day=2026-09-05', false);
    $start = ($this->at)('2026-09-02 10:00')->getTimestamp();
    $this->get("/foglalas?service={$service->id}&day=2026-09-02")->assertSee("at={$start}", false)->assertSee('2026. szeptember 2., szerda');
    $query = ['service' => $service->id, 'day' => '2026-09-02', 'at' => (string) $start];
    $this->get('/foglalas?'.http_build_query($query))->assertSee('Foglalás fizetési kötelezettséggel')->assertSee('2026. szeptember 2., szerda 10:00–11:00');

    // A part for the script: only the step, no page around it.
    expect($this->get('/foglalas?_part=1&'.http_build_query($query))->assertOk()->getContent())->toStartWith('<div class="b-bk-frame"');
    ($this->send)($query, ['email' => 'rossz'])->assertUnprocessable()->assertSee('aria-invalid="true"', false)->assertSee('Kiss Éva');
    ($this->send)($query, [], ['Sec-Fetch-Site' => 'cross-site'])->assertUnprocessable();
    ($this->send)($query, ['_website' => 'x'])->assertRedirect();
    expect(Booking::query()->count())->toBe(0);

    $url = (string) ($this->send)([...$query, '_part' => 1], ['note' => '[link](https://x.example)'])->assertOk()->json('url');
    $booking = Booking::query()->sole();
    expect($booking)->status->toBe('confirmed')->email->toBe('eva@example.com')->due->toBe(0)->and($url)->toStartWith('/foglalas/'.strtolower($booking->id).'-')->toEndWith('?uj=1');
    Mail::assertQueued(CustomerLetter::class, fn (CustomerLetter $mail): bool => $mail->kind === 'confirmed' && $mail->hasTo('eva@example.com'));
    Mail::assertQueued(SiteLetter::class, fn (SiteLetter $mail): bool => $mail->what === 'new' && $mail->hasTo('bolt@example.com'));
    (new CustomerLetter($booking->id, 'confirmed'))->locale('hu')->assertSeeInHtml('Kiss Éva')->assertSeeInHtml('calendar.google.com')->assertHasSubject('Visszaigazolás: Hajvágás, 2026. szeptember 2., szerda 10:00–11:00');
    expect((new CustomerLetter($booking->id, 'confirmed'))->attachments())->toHaveCount(1);
    (new SiteLetter($booking->id, 'new'))->assertDontSeeInHtml('href="https://x.example"');

    // The same time again: somebody has it.
    ($this->send)($query, [])->assertUnprocessable()->assertSee('közben lefoglalták');

    $page = explode('?', $url)[0];
    $this->get($url)->assertOk()->assertSee('Köszönjük, lefoglaltuk!')->assertSee('data-cms-measure', false);
    $this->get($page)->assertOk()->assertDontSee('data-cms-measure', false);
    $this->get($page.'x')->assertNotFound();
    $this->get(substr($page, 0, -1).(str_ends_with($page, '0') ? '1' : '0'))->assertNotFound();
    expect($this->get($page.'/naptar.ics')->assertOk()->getContent())->toContain('SUMMARY:Hajvágás')->not->toContain('Kiss');

    // Its own time counts as free when it is moved.
    $this->get($page.'/modosit?day=2026-09-02')->assertOk()->assertSee('10:30');
    $this->post($page.'/modosit', ['at' => ($this->at)('2026-09-02 10:30')->getTimestamp()], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect();
    expect($booking->fresh()?->starts_at?->setTimezone('Europe/Budapest')->format('H:i'))->toBe('10:30');
    $this->post($page, ['do' => 'cancel'], ['Sec-Fetch-Site' => 'cross-site']);
    expect($booking->fresh()?->status)->toBe('confirmed');
    $this->post($page, ['do' => 'cancel'], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect();
    expect($booking->fresh())->status->toBe('cancelled')->holds->toBeFalse()->and(($this->times)($service, '2026-09-02'))->toContain('10:30');

    // Too late to call off: a day before it.
    $late = ($this->book)($service, '2026-09-01 15:00');
    $this->post(app(Links::class)->path($late), ['do' => 'cancel'], ['Sec-Fetch-Site' => 'same-origin']);
    expect($late->fresh()?->status)->toBe('confirmed')->and($other->enabled)->toBeTrue();
});

test('approval: a request may leave the time open, the first one accepted wins', function (): void {
    $service = ($this->service)(['approval' => true, 'holds' => false]);
    $first = ($this->book)($service, '2026-09-02 10:00');
    $second = ($this->book)($service, '2026-09-02 10:00', person: ['email' => 'b@example.com']);
    expect($first->status)->toBe('pending')->and($second->holds)->toBeFalse();
    $url = app(Links::class)->decide($second);
    $this->get($url)->assertOk()->assertSee('Elfogadom')->assertSee('b@example.com');
    // A link of the letter alone decides nothing (mail scanners open it).
    expect($second->fresh()?->status)->toBe('pending');
    $this->post($url, ['do' => 'accept'], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect();
    expect($second->fresh()?->status)->toBe('confirmed');
    $this->post(app(Links::class)->decide($first), ['do' => 'accept'], ['Sec-Fetch-Site' => 'same-origin'])->assertOk()->assertSee('közben lefoglalták');
    $this->post(app(Links::class)->decide($first), ['do' => 'decline', 'message' => 'Sajnos betelt.'], ['Sec-Fetch-Site' => 'same-origin']);
    expect($first->fresh()?->status)->toBe('cancelled');
    Mail::assertQueued(CustomerLetter::class, fn (CustomerLetter $mail): bool => $mail->kind === 'cancelled' && $mail->message === 'Sajnos betelt.');
    // The customer's own link does not decide.
    $this->get('/foglalas/dontes/'.basename(app(Links::class)->path($first)))->assertNotFound();
});

test('whole days, groups, numbers of a queue and asking for a price', function (): void {
    $days = ($this->service)(['kind' => 'days', 'units_min' => 2, 'units_max' => 7, 'price' => 100000000, 'names' => ['hu' => 'Bicikli']]);
    $this->get("/foglalas?service={$days->id}&day=2026-09-03")->assertSee('until=2026-09-04', false)->assertSee('2 nap · 20')
        // A Saturday is closed: it cannot end there, but may go on over it.
        ->assertDontSee('until=2026-09-05', false)->assertSee('until=2026-09-07', false);
    ($this->send)(['service' => $days->id, 'day' => '2026-09-03', 'until' => '2026-09-07'], [])->assertRedirect();
    expect(Booking::query()->sole())->units->toBe(5)->price->toBe(500000000);
    $this->get("/foglalas?service={$days->id}&day=2026-09-02")->assertDontSee('until=2026-09-0', false);

    $group = ($this->service)(['kind' => 'group', 'names' => ['hu' => 'Jóga'], 'capacity' => 3]);
    $session = tap(new Session)->forceFill(['service_id' => $group->id, 'starts_at' => ($this->at)('2026-09-12 18:00')->utc(), 'ends_at' => ($this->at)('2026-09-12 19:00')->utc(), 'capacity' => 3]);
    $session->save();
    $this->get("/foglalas?service={$group->id}")->assertSee('3 szabad hely');
    ($this->send)(['service' => $group->id, 'session' => $session->id], ['people' => 2])->assertRedirect();
    ($this->send)(['service' => $group->id, 'session' => $session->id], ['people' => 2, 'email' => 'b@example.com'])->assertUnprocessable();
    expect($session->left())->toBe(1);

    $queue = ($this->service)(['kind' => 'queue', 'names' => ['hu' => 'Ügyfélszolgálat'], 'capacity' => 2]);
    foreach ([1, 2] as $number) {
        ($this->send)(['service' => $queue->id, 'day' => '2026-09-14'], ['email' => "q{$number}@example.com"])->assertRedirect();
    }
    expect(Booking::query()->where('kind', 'queue')->orderBy('queue_number')->pluck('queue_number')->all())->toBe([1, 2]);
    ($this->send)(['service' => $queue->id, 'day' => '2026-09-14'], [])->assertUnprocessable();

    $quote = ($this->service)(['kind' => 'request', 'names' => ['hu' => 'Felújítás'], 'payment' => 'full', 'price' => 10000]);
    ($this->send)(['service' => $quote->id], ['wanted_day' => '2026-09-20', 'wanted_part' => 'morning'])->assertUnprocessable();
    ($this->send)(['service' => $quote->id], ['wanted_day' => '2026-09-20', 'wanted_part' => 'morning', 'note' => 'Két szoba'])->assertRedirect();
    expect(Booking::query()->where('kind', 'request')->sole())->status->toBe('pending')->holds->toBeFalse()->starts_at->toBeNull()->due->toBe(0);
});

test('the waiting list, the reminder, and what is over', function (): void {
    app(Settings::class)->set(['booking.rules' => ['wait' => true], 'booking.hours' => ['wed' => [['09:00', '10:00']]]]);
    $service = ($this->service)(['minutes' => 60]);
    $booking = ($this->book)($service, '2026-09-09 09:00');
    $this->get("/foglalas?service={$service->id}&month=2026-09")->assertSee('wait=2026-09-09', false);
    ($this->send)(['service' => $service->id, 'wait' => '2026-09-09'], ['join' => '1', 'email' => 'var@example.com'])->assertRedirect('/foglalas/sajat?kesz=varolista');
    ($this->send)(['service' => $service->id, 'wait' => '2026-09-09'], ['join' => '1', 'email' => 'var2@example.com']);
    event(new MinutePassed);
    Mail::assertNotQueued(WaitLetter::class);
    app(Bookings::class)->cancel($booking, true);
    event(new MinutePassed);
    event(new MinutePassed);
    // One after the other.
    Mail::assertQueued(WaitLetter::class, 1);
    $this->travel(3)->hours();
    event(new MinutePassed);
    Mail::assertQueued(WaitLetter::class, 2);
    (new WaitLetter(Wait::query()->firstOrFail()->id))->assertSeeInHtml('Hajvágás');

    $again = ($this->book)($service, '2026-09-09 09:00');
    event(new MinutePassed);
    Mail::assertNotQueued(CustomerLetter::class, fn (CustomerLetter $mail): bool => $mail->kind === 'reminder');
    $this->travelTo(($this->at)('2026-09-08 09:30'));
    event(new MinutePassed);
    event(new MinutePassed);
    expect(Mail::queued(CustomerLetter::class, fn (CustomerLetter $mail): bool => $mail->kind === 'reminder'))->toHaveCount(1);
    expect(app(BookingsCard::class)->card()->jsonSerialize())->toMatchArray(['value' => '0']);
    $this->travelTo(($this->at)('2026-09-10 00:01'));
    event(new MinutePassed);
    expect($again->fresh()?->status)->toBe('completed')->and(Wait::query()->count())->toBe(0);
});

test('a customer finds the own bookings through a letter, and nobody learns who has one', function (): void {
    ($this->book)(($this->service)(), '2026-09-02 10:00');
    $ask = fn (string $email) => $this->post('/foglalas/sajat', ['email' => $email], ['Sec-Fetch-Site' => 'same-origin']);
    $ask('senki@example.com')->assertRedirect('/foglalas/sajat?kesz=level');
    Mail::assertNotQueued(PortalLetter::class);
    $ask('EVA@example.com')->assertRedirect('/foglalas/sajat?kesz=level');
    $url = '';
    Mail::assertQueued(PortalLetter::class, function (PortalLetter $mail) use (&$url): bool {
        $url = $mail->url;

        return $mail->hasTo('eva@example.com') && ! str_contains($mail->url, 'example.com/foglalas/sajat/eva');
    });
    $this->get($url)->assertOk()->assertSee('Hajvágás');
    $this->travel(31)->minutes();
    $this->get($url)->assertOk()->assertSee('lejárt')->assertDontSee('Hajvágás');
});

test('the admin: services, settings, bookings, only for who may', function (): void {
    $this->withoutVite();
    $developer = User::factory()->developer()->create();
    $this->actingAs($developer);
    $service = ['names' => ['hu' => 'Masszázs'], 'texts' => [], 'kind' => 'time', 'minutes' => 60, 'units_min' => 1, 'units_max' => 1, 'step' => 30, 'buffer_before' => 0, 'buffer_after' => 0, 'price' => '9000', 'payment' => 'percent', 'deposit' => '20',
        'notice_hours' => 2, 'horizon_days' => 60, 'approval' => false, 'holds' => true, 'capacity' => 1, 'weeks_max' => 1, 'hours' => null, 'staff' => [], 'locations' => [], 'color' => '#AA0000', 'enabled' => true];
    $this->post('/admin/booking/services', $service)->assertSessionHasNoErrors()->assertRedirect();
    $saved = Service::query()->sole();
    expect($saved)->price->toBe(90000000)->deposit->toBe(20)->color->toBe('#aa0000')->staff->toBeNull();
    $this->put("/admin/booking/services/{$saved->id}", [...$service, 'deposit' => '120'])->assertSessionHasErrors('deposit');
    $this->put("/admin/booking/services/{$saved->id}", [...$service, 'names' => ['hu' => '']])->assertSessionHasErrors('names.hu');
    $this->put('/admin/booking/settings/hours', ['hours' => ['mon' => [['10:00', '12:00'], ['11:00', '14:00'], ['x', 'y']]]])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('booking.hours'))->toBe(['mon' => [['10:00', '14:00']]]);
    $this->put('/admin/booking/settings/staff', ['list' => [['id' => null, 'name' => 'Anna', 'enabled' => true, 'hours' => null, 'role' => 'Masszőr', 'email' => 'anna@example.com', 'locations' => []]]])->assertSessionHasNoErrors();
    $anna = Staff::query()->sole();

    $write = ['service' => $saved->id, 'staff' => $anna->id, 'location' => null, 'start' => '2026-09-05T20:00', 'units' => 1, 'name' => 'Nagy Pál', 'email' => 'pal@example.com', 'phone' => '', 'note' => '', 'tell' => false];
    // Outside the opening hours too, but never two at once.
    $this->post('/admin/booking/list', $write)->assertSessionHasNoErrors();
    $this->post('/admin/booking/list', [...$write, 'start' => '2026-09-05T20:30'])->assertSessionHasErrors('start');
    $booking = Booking::query()->sole();
    Mail::assertNothingQueued();
    // Not deleted while somebody is waiting for them.
    $this->put('/admin/booking/settings/staff', ['list' => []])->assertSessionHasErrors('list');

    foreach (['/list', '/services', '/settings', '/list?view=all&q=nagy'] as $path) {
        $this->get('/admin/booking'.$path)->assertOk();
    }

    expect($this->get('/admin/booking/list/export?view=all')->streamedContent())->toContain('Nagy Pál');
    $this->put("/admin/booking/list/{$booking->id}", ['do' => 'move', 'start' => '2026-09-07T11:00', 'staff' => $anna->id])->assertSessionHasNoErrors();
    $this->put("/admin/booking/list/{$booking->id}", ['do' => 'cancel', 'message' => 'Betegség'])->assertSessionHasNoErrors();
    $this->put("/admin/booking/list/{$booking->id}", ['do' => 'complete'])->assertSessionHasErrors('do');

    // The feed of the site's own calendar.
    $this->post('/admin/booking/feed', ['on' => true]);
    $feed = (string) app(BookingFeed::class)->url();
    $this->get($feed)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $this->get('/foglalas/'.str_repeat('a', 40).'.ics')->assertNotFound();
    $this->delete("/admin/booking/list/{$booking->id}")->assertRedirect();
    expect(Booking::query()->count())->toBe(0);

    $role = Role::query()->forceCreate(['key' => 'pult', 'name' => 'Pult', 'capabilities' => ['booking.manage']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]))->get('/admin/booking/list')->assertOk();
    $this->get('/admin/booking/services')->assertForbidden();
    $this->put('/admin/booking/settings/hours', ['hours' => []])->assertForbidden();
    $other = ($this->book)($saved, '2026-09-07 10:00', ['staffId' => $anna->id]);
    $date = new Session;
    $date->forceFill(['service_id' => $saved->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'capacity' => 1])->save();
    $none = Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => []]);
    $this->actingAs(User::factory()->create(['role_id' => $none->id]))->get('/admin/booking/list')->assertForbidden();
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'booking.')) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
            $path = '/'.str_replace(['{service}', '{booking}', '{session}', '{part}'], [$saved->id, $other->id, $date->id, 'rules'], $route->uri());
            $this->json($method, $path, $write)->assertForbidden();
            $checked++;
        }
    }

    expect($checked)->toBe(15);
});

test('the privacy tools find, erase and forget the bookings', function (): void {
    $booking = ($this->book)(($this->service)(), '2026-09-02 10:00', person: ['phone' => '+36 1 234']);
    $source = app(PersonalData::class)->sources()['bookings'];
    expect($source->find('eva@example.com')[0]['fields'])->toContain('+36 1 234')->and($source->purge(now()->addYear()->toImmutable()))->toBe(1);
    $booking = ($this->book)(Service::query()->firstOrFail(), '2026-09-02 10:00');
    expect($source->purge(now()->addMinute()->toImmutable()))->toBe(0)->and($source->erase('EVA@example.com'))->toBe(1)->and($booking->fresh())->toBeNull();
});
