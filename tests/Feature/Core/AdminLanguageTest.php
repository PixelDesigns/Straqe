<?php

declare(strict_types=1);

use App\Content\Schema\SchemaRepository;
use App\Core\Language\AdminLanguage;
use App\Core\Language\LocalizedText;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Notifications\AccountAlert;
use App\Core\Notifications\UserInvitation;
use App\Core\Settings\Settings;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/*
 * The admin in the language of who uses it (D-127). The languages of the
 * content are another matter (TranslationTest).
 */
test('the admin speaks the language of the user', function (): void {
    $user = User::factory()->admin()->withTwoFactor()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin')->assertOk()->assertSee('<html lang="en"', false)
        ->assertSee('Dashboard')->assertDontSee('Kezdőlap');
    $this->get('/admin/users')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.role', 'Administrator'));
    $this->patch('/admin/account/profile', ['name' => '', 'email' => $user->email])
        ->assertSessionHasErrors(['name' => 'The name is required.']);
});

test('everyone picks their own language on the profile page', function (): void {
    $user = User::factory()->create(['locale' => 'hu']);

    $this->actingAs($user)->patch('/admin/account/profile', ['name' => $user->name, 'email' => $user->email, 'language' => 'en'])->assertSessionHasNoErrors();
    expect($user->refresh()->locale)->toBe('en');
    $this->get('/admin/account/profile')->assertSee('<html lang="en"', false);

    $this->patch('/admin/account/profile', ['name' => $user->name, 'email' => $user->email, 'language' => 'xx'])->assertSessionHasErrors('language');
});

test('the sign-in page remembers the last language, or uses that of the site', function (): void {
    $this->get('/admin/login')->assertSee('<html lang="hu"', false);
    $this->withCookie(AdminLanguage::COOKIE, 'en')->get('/admin/login')->assertSee('<html lang="en"', false);
    $this->withCookie(AdminLanguage::COOKIE, '../en')->get('/admin/login')->assertSee('<html lang="hu"', false);

    app(Settings::class)->set(['site.locale' => 'sk']);
    expect(app(AdminLanguage::class)->ofSite())->toBe('en');
});

test('letters go out in the language of who gets them', function (): void {
    Notification::fake();
    $english = User::factory()->admin()->create(['locale' => 'en']);
    $hungarian = User::factory()->admin()->create(['locale' => 'hu']);

    $this->actingAs($hungarian)->post('/admin/users', ['name' => 'New Colleague', 'email' => 'new@example.com', 'role_id' => Role::query()->where('key', Role::EDITOR)->value('id'), 'language' => 'en'])
        ->assertSessionHasNoErrors();
    $invited = User::query()->where('email', 'new@example.com')->sole();
    expect($invited->locale)->toBe('en');
    Notification::assertSentTo($invited, UserInvitation::class, fn ($letter, $channels, $to, $locale): bool => $locale === 'en');

    User::factory()->admin()->create();
    Notification::assertSentTo($english, AccountAlert::class, fn ($letter, $channels, $to, $locale): bool => $locale === 'en');
    Notification::assertSentTo($hungarian, AccountAlert::class, fn ($letter, $channels, $to, $locale): bool => $locale === 'hu');
});

test('an English letter has no Hungarian left in it', function (): void {
    Mail::fake();
    $user = User::factory()->create(['locale' => 'en', 'name' => 'Ann', 'email' => 'ann@example.com']);
    app()->setLocale('en');

    foreach ([new UserInvitation('https://example.com'), new AccountAlert('created', 'Ann', null, 'https://example.com')] as $letter) {
        expect((string) $letter->toMail($user)->render())->not->toMatch('/[áéíóöőúüű]/iu');
    }
});

test('the content types name themselves in the language of the reader', function (): void {
    app()->setLocale('en');
    expect(app(SchemaRepository::class)->get()->type('page')?->singular)->toBe('Page');
    app()->setLocale('hu');
    expect(app(SchemaRepository::class)->get()->type('page')?->singular)->toBe('Oldal');

    expect(LocalizedText::of(['hu' => 'Oldal', 'en' => 'Page'], 'sk'))->toBe('Page')
        ->and(LocalizedText::of(['hu' => 'Oldal'], 'sk'))->toBe('Oldal')
        ->and(LocalizedText::of('Oldal', 'en'))->toBe('Oldal')
        ->and(LocalizedText::isValid(['hu' => '']))->toBeFalse()
        ->and(LocalizedText::isValid(['magyar' => 'Oldal']))->toBeFalse();
});

test('no page of the admin sends Hungarian texts to an English user', function (): void {
    $user = User::factory()->role(Role::DEVELOPER)->withTwoFactor()->create(['locale' => 'en', 'name' => 'Ann', 'email' => 'ann@example.com']);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $found = [];
    $opened = 0;

    /** @var RouteDefinition $route */
    foreach (Route::getRoutes()->getRoutes() as $route) {
        // The design's names, the cookie texts and the built-in words of the booking letters are the site's own data, in its language.
        if (in_array($route->uri(), ['admin/design', 'admin/site/consent', 'admin/booking/settings'], true)) {
            continue;
        }

        if (! in_array('GET', $route->methods(), true) || ! Str::startsWith($route->uri(), 'admin') || str_contains($route->uri(), '{')) {
            continue;
        }

        $response = $this->get('/'.$route->uri());

        if ($response->baseResponse->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || ! is_string($response->getContent())) {
            continue;
        }

        $opened++;
        $text = html_entity_decode($response->getContent());
        $text = (string) json_decode('"'.str_replace(['\\"', '"', "\n", "\r", "\t"], ['\\u0022', '\\u0022', ' ', ' ', ' '], $text).'"') ?: $text;
        preg_match_all('/[^":<>]*[áéóöőúűÁÉÓÖŐÚŰ][^":<>]*/u', $text, $match);

        foreach (array_unique($match[0]) as $line) {
            $line = trim($line);
            $line === 'São Tomé & Príncipe' || $found[$route->uri()][] = mb_substr($line, 0, 120);
        }
    }

    expect($opened)->toBeGreaterThan(40)->and($found)->toBe([]);
});
