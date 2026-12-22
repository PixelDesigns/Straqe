<?php

declare(strict_types=1);

use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $this->public = openssl_pkey_get_details($key)['key'];
    $this->credentials = json_encode(['type' => 'service_account', 'client_email' => 'cms@projekt.iam.gserviceaccount.com', 'private_key' => $private, 'token_uri' => 'https://oauth2.googleapis.com/token']);
    $this->configure = fn () => app(Settings::class)->set(['analytics.property_id' => '123456789', 'analytics.credentials' => $this->credentials]);
    $this->google = fn (?array $batch = null, int $status = 200) => Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'hozzaferes', 'expires_in' => 3600]),
        'https://analyticsdata.googleapis.com/*' => Http::response($batch ?? ['reports' => [
            ['rows' => [
                ['dimensionValues' => [['value' => 'date_range_0']], 'metricValues' => [['value' => '120'], ['value' => '150'], ['value' => '400']]],
                ['dimensionValues' => [['value' => 'date_range_1']], 'metricValues' => [['value' => '100'], ['value' => '130'], ['value' => '300']]],
            ]],
            ['rows' => [['dimensionValues' => [['value' => now()->format('Ymd')]], 'metricValues' => [['value' => '15'], ['value' => '40']]]]],
            ['rows' => [['dimensionValues' => [['value' => '/rolunk']], 'metricValues' => [['value' => '90']]]]],
            ['rows' => [['dimensionValues' => [['value' => 'Organic Search']], 'metricValues' => [['value' => '80']]]]],
            ['rows' => [['dimensionValues' => [['value' => 'mobile']], 'metricValues' => [['value' => '70']]]]],
        ]], $status),
    ]);
});

test('the dashboard gets the visits of GA4, signed in with the service account', function (): void {
    ($this->configure)();
    ($this->google)();

    $this->actingAs(User::factory()->create())->getJson('/admin/dashboard/analytics?days=7')->assertOk()
        ->assertJsonPath('configured', true)
        ->assertJsonPath('report.totals.users', [120, 100])
        ->assertJsonPath('report.totals.views', [400, 300])
        ->assertJsonPath('report.pages.0', ['path' => '/rolunk', 'views' => 90])
        ->assertJsonPath('report.sources.0.name', 'Organic Search')
        ->assertJsonCount(7, 'report.daily')
        ->assertJsonPath('report.daily.6.users', 15)
        ->assertJsonPath('report.daily.0.users', 0);

    // The sign-in is a JWT signed with the service account's key, for reading only.
    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }

        [$header, $claims, $signature] = explode('.', $request['assertion']);
        $decode = fn (string $part): string => base64_decode(strtr($part, '-_', '+/'));
        $payload = json_decode($decode($claims), true);

        return openssl_verify("{$header}.{$claims}", $decode($signature), $this->public, OPENSSL_ALGO_SHA256) === 1
            && $payload['iss'] === 'cms@projekt.iam.gserviceaccount.com'
            && $payload['scope'] === 'https://www.googleapis.com/auth/analytics.readonly';
    });
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://analyticsdata.googleapis.com/v1beta/properties/123456789:batchRunReports'
        && $request->hasHeader('Authorization', 'Bearer hozzaferes') && count($request['requests']) === 5);
});

test('the numbers are kept for an hour', function (): void {
    ($this->configure)();
    ($this->google)();
    $editor = User::factory()->create();

    $this->actingAs($editor)->getJson('/admin/dashboard/analytics?days=28')->assertOk();
    $this->actingAs($editor)->getJson('/admin/dashboard/analytics?days=28')->assertOk();

    Http::assertSentCount(2);
});

test('a property the account may not read says what to do, in Hungarian', function (): void {
    ($this->configure)();
    ($this->google)(['error' => ['message' => 'denied']], 403);

    $this->actingAs(User::factory()->create())->getJson('/admin/dashboard/analytics')
        ->assertJsonPath('configured', true)
        ->assertJson(fn ($json) => $json->where('error', fn (string $text): bool => str_contains($text, 'cms@projekt.iam.gserviceaccount.com') && str_contains($text, 'Megtekintő'))->etc());
});

test('without settings the dashboard is told so', function (): void {
    $this->actingAs(User::factory()->create())->getJson('/admin/dashboard/analytics')->assertExactJson(['configured' => false]);
});

test('the key is kept encrypted, never shown, and must be a service account key', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put('/admin/site/analytics', ['property_id' => '123456789', 'credentials' => '{"type":"user"}'])->assertSessionHasErrors('credentials');
    $this->actingAs($admin)->put('/admin/site/analytics', ['property_id' => 'G-ABC123', 'credentials' => ''])->assertSessionHasErrors('property_id');
    $this->actingAs($admin)->put('/admin/site/analytics', ['property_id' => '123456789', 'credentials' => $this->credentials])->assertSessionHasNoErrors();

    $raw = (string) DB::table('settings')->where('key', 'analytics.credentials')->value('value');
    expect($raw)->not->toContain('PRIVATE KEY');
    $this->actingAs($admin)->get('/admin/site/analytics')->assertOk()->assertDontSee('PRIVATE KEY')
        ->assertInertia(fn ($page) => $page->where('account', 'cms@projekt.iam.gserviceaccount.com'));

    ($this->google)();
    $this->actingAs($admin)->postJson('/admin/site/analytics/check')->assertOk()->assertJson(['ok' => true]);
});

test('the settings are for admins; the numbers for those who may see them', function (): void {
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $nobody = User::factory()->role('semmi')->create();

    $this->actingAs($nobody)->get('/admin/site/analytics')->assertForbidden();
    $this->actingAs($nobody)->put('/admin/site/analytics', ['property_id' => '1'])->assertForbidden();
    $this->actingAs($nobody)->postJson('/admin/site/analytics/check')->assertForbidden();
    $this->actingAs($nobody)->getJson('/admin/dashboard/analytics')->assertForbidden();
    $this->actingAs($nobody)->get('/admin')->assertInertia(fn ($page) => $page->where('analytics.canView', false));
    $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn ($page) => $page->where('analytics.canView', true)->where('analytics.canSetUp', false));
});
