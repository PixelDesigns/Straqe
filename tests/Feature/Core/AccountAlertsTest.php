<?php

declare(strict_types=1);

use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Notifications\AccountAlert;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    Notification::fake();
});

test('a new account with full rights tells every administrator', function (): void {
    User::factory()->create();
    Notification::assertNothingSent();

    User::factory()->admin()->create();
    Notification::assertSentTo($this->admin, AccountAlert::class, fn (AccountAlert $alert): bool => str_contains((string) $alert->toMail()->subject, 'Új adminisztrátor'));
});

test('getting full rights, a new e-mail address or password of an administrator is told', function (): void {
    $editor = User::factory()->create(['email' => 'regi@pelda.hu']);
    $editor->forceFill(['role_id' => Role::query()->where('key', Role::ADMIN)->value('id')])->save();
    Notification::assertSentTo($this->admin, AccountAlert::class, fn (AccountAlert $alert): bool => str_contains((string) $alert->toMail()->subject, 'Teljes jogot'));

    Notification::fake();
    $editor->update(['email' => 'uj@pelda.hu']);
    Notification::assertSentTo($this->admin, AccountAlert::class);
    // The old address hears it too: it may be the real owner's.
    Notification::assertSentOnDemand(AccountAlert::class, fn ($alert, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'regi@pelda.hu');

    Notification::fake();
    $editor->update(['password' => Hash::make(Str::random())]);
    Notification::assertSentTo($this->admin, AccountAlert::class, fn (AccountAlert $alert): bool => str_contains((string) $alert->toMail()->subject, 'jelszava'));

    // An editor's own changes are nobody's business.
    Notification::fake();
    User::factory()->create()->update(['password' => Hash::make(Str::random())]);
    Notification::assertNothingSent();
});

test('the background tasks page shows failed tasks; they can be tried again or let go', function (): void {
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Forms\\Mail\\SubmissionNotification', 'job' => 'x', 'data' => []]), 'exception' => "Connection refused\n#0 trace", 'failed_at' => now()]);

    $this->actingAs(User::factory()->developer()->create())->get('/admin/system/jobs')->assertOk()
        ->assertInertia(fn ($page) => $page->component('system/Jobs')->where('failed.0.name', 'SubmissionNotification')->where('failed.0.error', 'Connection refused')->where('failedCount', 1));

    $this->actingAs(User::factory()->developer()->create())->post("/admin/system/jobs/failed/{$uuid}/retry")->assertRedirect();
    expect(DB::table('failed_jobs')->count())->toBe(0)->and(DB::table('jobs')->count())->toBe(1);

    $other = (string) Str::uuid();
    DB::table('failed_jobs')->insert(['uuid' => $other, 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    $this->actingAs(User::factory()->developer()->create())->delete("/admin/system/jobs/failed/{$other}")->assertRedirect();
    expect(DB::table('failed_jobs')->count())->toBe(0);

    $this->actingAs(User::factory()->create())->get('/admin/system/jobs')->assertForbidden();
    $this->actingAs(User::factory()->create())->post("/admin/system/jobs/failed/{$other}/retry")->assertForbidden();
});
