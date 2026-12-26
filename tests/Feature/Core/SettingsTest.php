<?php

declare(strict_types=1);

use App\Core\Models\ActivityLogEntry;
use App\Core\Models\User;
use App\Core\Notifications\TestMail;
use App\Core\Settings\RuntimeConfiguration;
use App\Core\Settings\Settings;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

$mail = [
    'host' => 'mail.example.com', 'port' => 465, 'encryption' => 'tls',
    'username' => 'info@example.com', 'password' => 'smtp-titok',
    'from_address' => 'info@example.com', 'from_name' => '',
];

test('settings keep their type and fall back to the default', function (): void {
    $settings = app(Settings::class);
    expect($settings->get('site.timezone'))->toBe('Europe/Budapest');

    $settings->set(['site.name' => 'Őrült Űrhajó', 'mail.port' => 587]);

    expect($settings->get('site.name'))->toBe('Őrült Űrhajó')
        ->and($settings->get('mail.port'))->toBe(587);
    $settings->get('site.unknown');
})->throws(InvalidArgumentException::class);

test('saving the general settings changes the site', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->put('/admin/site/general', ['name' => 'Minta Kft.', 'locale' => 'en', 'timezone' => 'Europe/London', 'date_format' => 'iso'])
        ->assertSessionHasNoErrors();

    app(RuntimeConfiguration::class)->apply();
    expect(config('app.name'))->toBe('Minta Kft.')
        ->and(ActivityLogEntry::query()->where('action', 'settings.updated')->sole()->meta)->toBe(['section' => 'general']);
});

test('the admin gets its own icon, from this site only', function (): void {
    $admin = User::factory()->admin()->create();
    $general = ['name' => 'Minta Kft.', 'locale' => 'hu', 'timezone' => 'Europe/Budapest', 'date_format' => 'numeric'];
    $this->actingAs($admin);

    foreach (['https://pelda.hu/ikon.png', '//pelda.hu/ikon.png', '/media/a"onerror="x.png'] as $bad) {
        $this->put('/admin/site/general', [...$general, 'icon' => $bad])->assertSessionHasErrors('icon');
    }

    $this->put('/admin/site/general', [...$general, 'icon' => '/media/2026/12/ikon.svg'])->assertSessionHasNoErrors();
    $this->get('/admin')->assertInertia(fn ($page) => $page->where('adminIcon', '/media/2026/12/ikon.svg'))
        ->assertSee('<link rel="icon" href="/media/2026/12/ikon.svg">', false);
    $this->get('/admin/site/general')->assertInertia(fn ($page) => $page->where('values.icon', '/media/2026/12/ikon.svg'));

    // Empty: the built-in one again.
    $this->put('/admin/site/general', [...$general, 'icon' => ''])->assertSessionHasNoErrors();
    // With a mark of its content: a replaced icon shows at once, whatever the browser kept.
    $this->get('/admin')->assertSee('href="/assets/favicon.svg?v='.substr((string) md5_file(public_path('assets/favicon.svg')), 0, 8).'"', false);
});

test('the mail password is encrypted, and is never sent to the browser or the log', function () use ($mail): void {
    $this->actingAs(User::factory()->admin()->create())->put('/admin/site/mail', $mail)->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('mail.password'))->toBe('smtp-titok')
        ->and(DB::table('settings')->where('key', 'mail.password')->value('value'))->not->toContain('smtp-titok')
        ->and($this->get('/admin/site/mail')->getContent())->not->toContain('smtp-titok')
        ->and(ActivityLogEntry::query()->get()->toJson())->not->toContain('smtp-titok');

    app(RuntimeConfiguration::class)->apply();
    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.password'))->toBe('smtp-titok');
});

test('an empty password keeps the saved one, but not for another server', function () use ($mail): void {
    $this->actingAs(User::factory()->admin()->create());
    $this->put('/admin/site/mail', $mail);

    $this->put('/admin/site/mail', [...$mail, 'password' => '', 'from_name' => 'Minta']);
    expect(app(Settings::class)->get('mail.password'))->toBe('smtp-titok');

    // Every letter goes through the server: an open session is not enough to change it.
    $this->put('/admin/site/mail', [...$mail, 'password' => '', 'host' => 'evil.example.com'])->assertSessionHasErrors('current_password');
    expect(app(Settings::class)->string('mail.host'))->toBe($mail['host']);

    $this->put('/admin/site/mail', [...$mail, 'password' => '', 'host' => 'evil.example.com', 'current_password' => 'password']);
    expect(app(Settings::class)->get('mail.password'))->toBeNull();
});

test('the test mail goes to the current user, and a failure is shown', function (): void {
    $admin = User::factory()->admin()->create();
    Notification::fake();
    $this->actingAs($admin)->post('/admin/site/mail/test');
    Notification::assertSentTo($admin, TestMail::class);

    Notification::clearResolvedInstances();
    app()->forgetInstance(ChannelManager::class);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
    $this->post('/admin/site/mail/test')->assertSessionHasErrors('test');
});
