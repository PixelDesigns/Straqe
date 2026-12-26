<?php

declare(strict_types=1);

use App\Builder\Blocks\BlockText;
use App\Builder\Blocks\ClientTree;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Elements\ElementScripts;
use App\Builder\Rendering\ChartData;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;

/*
 * Charts (D-151). What every kind draws is in the shared samples
 * (tests/fixtures/builder/90–92); here: what is saved, where the numbers
 * come from and what reaches the visitor.
 */
beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save();

        return $entry->fresh();
    };
    $this->chart = fn (array $settings): array => ['id' => 'chart01', 'type' => 'chart', 'settings' => $settings, 'style' => []];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('only well-formed rows are saved, without their empty parts', function (): void {
    $this->actingAs($this->developer);
    $page = ($this->make)('page', 'Diagram');

    $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [($this->chart)(['kind' => 'bullet', 'cells' => 500, 'points' => [
        ['label' => ' Bevétel ', 'value' => '82', 'to' => '90.5', 'color' => '#ff0000', 'image' => '01jfx7k2m3n4p5q6r7s8t9v0wx', 'onclick' => 'x'],
        ['label' => '<script>', 'value' => '1e9', 'color' => 'red;}body{'],
        ['label' => '', 'value' => ''], 'szöveg',
    ]])]])->assertOk();

    // The picture does not exist, so it goes too.
    expect($page->fresh()->blocks[0]['settings'])->toBe(['kind' => 'bullet', 'points' => [
        ['label' => 'Bevétel', 'value' => '82', 'to' => '90.5', 'color' => '#ff0000'],
        ['label' => '<script>'],
    ], 'cells' => 60]);
    expect(ChartData::store(array_fill(0, 150, ['label' => 'a'])))->toHaveCount(100);

    $html = (string) $this->get($page->path)->assertOk()->getContent();
    expect($html)->toContain('data-cms-chart="bullet"')->toContain('&lt;script&gt;</span>')
        // The numbers are in a table too, and the script comes without its comments.
        ->toContain('<th scope="row">Bevétel</th><td>82</td><td>90,5</td>')
        ->toContain('[data-cms-chart][data-motion]')->not->toContain('// Charts');
});

test('a chart reads the fields of published entries and the rows of a repeater field', function (): void {
    ($this->make)('referencia', 'Pékség', ['fields' => ['ev' => 2024], 'published_at' => now()->subDays(2)]);
    ($this->make)('referencia', 'Fogászat', ['fields' => ['ev' => 2025], 'published_at' => now()->subDay()]);
    ($this->make)('referencia', 'Titok', ['fields' => ['ev' => 2026], 'status' => EntryStatus::Draft]);
    $page = ($this->make)('page', 'Évek', ['blocks' => [
        ($this->chart)(['kind' => 'timeline', 'source' => 'query', 'value_from' => 'fields.ev', 'query' => ['source' => 'referencia', 'order' => 'oldest', 'limit' => 5, 'paginate' => true]]),
    ]]);

    $this->get($page->path)->assertOk()->assertSee('<th scope="row">Pékség</th><td>2024</td>', false)
        ->assertSee('<th scope="row">Fogászat</th><td>2025</td>', false)->assertDontSee('Titok');

    $shown = ($this->make)('referencia', 'Bolt', ['fields' => ['eredmenyek' => [['szam' => '120 db', 'szoveg' => 'rendelés'], ['szam' => '1 400 db', 'szoveg' => 'látogató']]]]);
    ($this->make)('type_template', 'Referencia', ['fields' => ['kind' => 'single', 'for_type' => 'referencia'], 'blocks' => [
        ($this->chart)(['source' => 'rows', 'rows' => ['dynamic' => 'fields.eredmenyek'], 'label_from' => 'row.szoveg']),
    ]]);

    $this->get($shown->path)->assertOk()->assertSee('<th scope="row">rendelés</th><td>120</td>', false)
        ->assertSee("<th scope=\"row\">látogató</th><td>1\u{a0}400</td>", false);
});

test('a client may change the rows, not how the chart looks', function (): void {
    $stored = [['id' => 'sec001', 'type' => 'section', 'settings' => [], 'style' => [], 'children' => [($this->chart)(['kind' => 'ring', 'points' => [['label' => 'a', 'value' => '1']]])]]];
    $sent = $stored;
    $sent[0]['children'][0]['settings'] = ['kind' => 'bars', 'save' => true, 'scale_max' => '5', 'points' => [['label' => 'b', 'value' => '2']]];

    expect(app(ClientTree::class)->merge($stored, $sent, [])[0]['children'][0]['settings'])->toBe(['kind' => 'ring', 'points' => [['label' => 'b', 'value' => '2']]]);
});

test('search and replace reaches the words of a chart, not its numbers', function (): void {
    $entry = new Entry;
    $entry->blocks = [($this->chart)(['points' => [['label' => '12 hét', 'value' => '12', 'text' => 'kb. 12']]])];

    app(BlockText::class)->walk($entry, fn (array $where, string $text): string => str_replace('12', '14', $text));

    expect($entry->blocks[0]['settings']['points'])->toBe([['label' => '14 hét', 'value' => '12', 'text' => 'kb. 14']]);
});

test('numbers are read the way people write them', function (string $text, string $locale, string $number): void {
    expect(ChartData::read($text, $locale))->toBe($number);
})->with([
    ['1 250 Ft', 'hu', '1250'], ['12,5%', 'hu', '12.5'], ['1.250', 'hu', '1250'], ['1.250', 'en', '1.25'], ['1,250', 'en', '1250'],
    ['1.250.000,75', 'de', '1250000.75'], ["\u{2212}3", 'hu', '-3'], ['0,125', 'hu', '0.125'], ['2026-12-26', 'hu', ''], ['10–15', 'hu', ''], ['nincs', 'hu', ''],
]);

test('the sample of a new chart is the one the panel knows, and every kind has one', function (): void {
    $samples = json_decode((string) file_get_contents(resource_path('builder/chart-samples.json')), true);
    $json = json_decode((string) file_get_contents(resource_path('builder/elements/chart/element.json')), true);

    expect(array_keys($samples))->toEqualCanonicalizing(app(ElementRegistry::class)->find('chart')?->setting('kind')['options']);

    foreach (['hu', 'en', 'de'] as $locale) {
        expect($json['initial']['points'][$locale])->toBe($samples['bars'][$locale]['points'])
            ->and($json['initial']['unit'][$locale])->toBe($samples['bars'][$locale]['settings']['unit']);

        foreach ($samples as $sample) {
            expect(ChartData::store($sample[$locale]['points']))->toBe($sample[$locale]['points']);
        }
    }
});

test('the script of the charts is whole after its comments are taken out', function (): void {
    $script = ElementScripts::inline('chart');

    expect($script)->toStartWith('(function(){')->toEndWith('})();')->not->toMatch('/^\s*\/\//m')
        ->and(substr_count($script, '{'))->toBe(substr_count($script, '}'));
});
