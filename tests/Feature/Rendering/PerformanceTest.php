<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Rendering\Performance\PerformanceCheck;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Rólunk', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save();
    $this->path = (string) $page->fresh()->path;
    $this->measurement = [
        'lcp' => 900, 'cls' => 0.02, 'ttfb' => 30, 'requests' => 9, 'weight' => 200_000,
        'types' => ['image' => 100_000, 'script' => 20_000, 'style' => 30_000, 'font' => 40_000, 'other' => 10_000],
        'hosts' => [], 'oversized' => [['url' => '/media/a.jpg', 'natural' => 2000, 'needed' => 800, 'wasted' => 90_000]], 'unsized' => [], 'lazy_lcp' => null,
        'server' => ['ms' => 80, 'queries' => 12, 'repeated' => 0, 'query_ms' => 5, 'memory_mb' => 20],
    ];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the page tells what it cost, only to the signed address and only for that page', function (): void {
    $url = $this->actingAs($this->developer)->getJson('/admin/system/performance/address?path='.urlencode($this->path))->assertOk()->json('url');
    $response = $this->get($url)->assertOk()->assertSee('Rólunk');
    $told = json_decode((string) $response->headers->get('X-CMS-Measure'), true);
    expect($told['queries'])->toBeGreaterThan(0)->and($told)->toHaveKeys(['ms', 'repeated', 'query_ms', 'memory_mb'])
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        // Drawn for the measurement: not kept for the visitors under any address.
        ->and((string) $response->getContent())->not->toContain('cms_measure');

    $this->get($this->path)->assertHeaderMissing('X-CMS-Measure');
    $this->get($this->path.'?cms_measure=9999999999.abc')->assertHeaderMissing('X-CMS-Measure');
    $this->get(str_replace($this->path, '/', $url))->assertHeaderMissing('X-CMS-Measure');
    $this->travel(6)->minutes();
    $this->get($url)->assertHeaderMissing('X-CMS-Measure');
});

test('the results are kept to compare with, the last ten of a page', function (): void {
    $this->actingAs($this->developer);
    $send = fn (array $changes = []) => $this->postJson('/admin/system/performance', ['path' => $this->path, 'device' => 'mobile', 'score' => 93, 'measurement' => $this->measurement, ...$changes]);

    foreach (range(1, 12) as $score) {
        $this->travel(1)->minutes();
        $send(['score' => $score])->assertOk();
    }

    $send(['device' => 'desktop'])->assertOk();
    expect(PerformanceCheck::query()->where('device', 'mobile')->orderBy('score')->pluck('score')->all())->toBe(range(3, 12));
    $this->get('/admin/system/performance')->assertOk()->assertInertia(fn ($page) => $page
        ->component('system/Performance')->has('checks', 11)->where('checks.0.device', 'desktop')
        ->where('checks.0.measurement.oversized.0.natural', 2000)
        ->where('pages.0.path', $this->path));
    // The dashboard has its card from now on: 93 and 12.
    expect(collect($this->get('/admin')->inertiaProps('cards'))->firstWhere('title', 'Teljesítmény')['value'])->toBe('53 / 100');

    $send(['score' => 101])->assertJsonValidationErrors('score');
    $send(['measurement' => [...$this->measurement, 'more' => 1]])->assertJsonValidationErrors('measurement');
});

test('only pages of the public site are measured, and only with the right', function (string $path): void {
    $this->actingAs($this->developer)->getJson('/admin/system/performance/address?path='.urlencode($path))->assertJsonValidationErrors('path');
})->with(['/admin/users', '//pelda.hu/x', 'https://pelda.hu', '/a?b=1', '/\\pelda.hu']);

test('an editor cannot measure', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get('/admin/system/performance')->assertForbidden();
    $this->getJson('/admin/system/performance/address?path=/')->assertForbidden();
    $this->postJson('/admin/system/performance', [])->assertForbidden();
});
