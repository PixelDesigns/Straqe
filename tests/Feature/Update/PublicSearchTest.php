<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\File;

// MariaDB only adds committed rows to a full-text index, so this works
// without the usual transaction.
beforeEach(function (): void {
    cleanDatabase();
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
});

afterEach(function (): void {
    // The next test that needs a clean database builds it.
    RefreshDatabaseState::$migrated = false;
    File::deleteDirectory(config()->string('cms.page_cache'));
});

test('the search finds published entries of public types only, and a page at its address can show them', function (): void {
    $make = function (string $type, string $title, EntryStatus $status = EntryStatus::Published): void {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => $status, 'published_at' => now()->subHour(), 'search_text' => 'kemencés pékség'])->save();
    };
    $make('referencia', 'Pékmester Kft.');
    $make('post', 'Kemencés történet');
    $make('referencia', 'Titkos pékség', EntryStatus::Draft);
    $make('global_section', 'Pékség sáv');

    $this->get('/kereses?q=kemencés')->assertOk()
        ->assertSee('Pékmester Kft.')->assertSee('Kemencés történet')
        ->assertDontSee('Titkos pékség')->assertDontSee('Pékség sáv');

    $search = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Keresés', $this->developer);
    $search->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'slug' => 'kereses', 'blocks' => [[
        'id' => 'loop01', 'type' => 'query-loop', 'settings' => ['query' => ['source' => 'current', 'order' => 'title', 'limit' => 10]], 'style' => [],
        'children' => [['id' => 'item01', 'type' => 'heading', 'settings' => ['text' => ['dynamic' => 'title']], 'style' => []]],
    ]]])->save();

    $this->get('/kereses?q=kemencés')->assertOk()
        ->assertSee('<h2 class="b-heading e-item01">Kemencés történet</h2><h2 class="b-heading e-item01">Pékmester Kft.</h2>', false);
});
