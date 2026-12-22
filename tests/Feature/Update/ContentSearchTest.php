<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Jobs\ReindexContent;
use App\Content\Models\Entry;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// MariaDB only adds committed rows to a full-text index, so this works
// without the usual transaction.
beforeEach(function (): void {
    cleanDatabase();
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
});

afterEach(function (): void {
    // The next test that needs a clean database builds it.
    RefreshDatabaseState::$migrated = false;
});

test('the search finds titles and texts, by the beginning of words and without accents', function (): void {
    $type = app(SchemaRepository::class)->get()->type('page');

    foreach (['Árvíztűrő tükörfúrógép' => 'Kertészeti szerszám', 'Kapcsolat' => 'Írj nekünk bátran', 'Az út vége' => '100% pamut'] as $title => $text) {
        $entry = app(EntryService::class)->create($type, $title, $this->developer);
        $entry->forceFill(['search_text' => $text])->save();
    }

    $find = fn (string $query): array => array_column($this->get('/admin/content/page?'.http_build_query(['search' => $query]))->assertOk()->inertiaProps('entries.data'), 'title');

    expect($find('tükörf'))->toBe(['Árvíztűrő tükörfúrógép'])
        ->and($find('arvizturo'))->toBe(['Árvíztűrő tükörfúrógép'])
        ->and($find('szerszám kertész'))->toBe(['Árvíztűrő tükörfúrógép'])
        ->and($find('nekünk'))->toBe(['Kapcsolat'])
        // Too short for the index, so looked up in the title.
        ->and($find('út'))->toBe(['Az út vége'])
        ->and($find('kapcsolat pamut'))->toBe([])
        // Characters with a meaning in the search syntax.
        ->and($find('+-"kapcsolat*()~<>@'))->toBe(['Kapcsolat'])
        ->and($find('%'))->toHaveCount(3);
});

test('a list of 1000 entries loads within 300 ms, filtered and sorted', function (): void {
    $words = ['weboldal', 'készítés', 'referencia', 'ügyfél', 'kampány', 'arculat', 'bolt', 'étterem'];
    $rows = [];

    for ($i = 0; $i < 1000; $i++) {
        $rows[] = [
            'id' => strtolower((string) Str::ulid()), 'type' => 'referencia', 'locale' => 'hu', 'translation_group' => strtolower((string) Str::ulid()),
            'title' => "Munka {$words[$i % 8]} {$i}", 'slug' => "munka-{$i}", 'path' => "/referenciak/munka-{$i}", 'status' => $i % 5 === 0 ? 'draft' : 'published',
            'published_at' => now()->subDays($i), 'author_id' => $this->developer->id, 'search_text' => str_repeat($words[$i % 8].' ', 300),
            'fields' => json_encode(['ugyfel' => "Ügyfél {$i}", 'ev' => 2000 + $i % 25, 'allapot' => 'kesz', 'leiras' => '<p>'.str_repeat('Hosszú szöveg. ', 400).'</p>']),
            'created_at' => now(), 'updated_at' => now()->subMinutes($i),
        ];
    }

    foreach (array_chunk($rows, 100) as $chunk) {
        DB::table('entries')->insert($chunk);
    }

    ReindexContent::dispatchSync();
    expect(DB::table('entry_field_index')->where('field_key', 'ev')->count())->toBe(Entry::query()->count());

    foreach (['', 'sort=ev&direction=desc&status=published', 'search=szöveg&sort=ugyfel&direction=asc', 'page=20', 'search=étterem&from=2024-01-01'] as $query) {
        $start = hrtime(true);
        $this->get("/admin/content/referencia?{$query}")->assertOk();
        $milliseconds = (hrtime(true) - $start) / 1_000_000;
        fwrite(STDERR, sprintf("  %-50s %d ms\n", $query, $milliseconds));

        expect($milliseconds)->toBeLessThan(300);
    }
});
