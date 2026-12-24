<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\Privacy\Disclosures;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;

/*
 * The elements of M17.4. What they draw is in the shared samples
 * (tests/fixtures/builder/77–79); here: what the server adds around them.
 */
beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create(['name' => 'Teszt <Elek>']);
    $this->make = function (string $type, string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes]);
        $entry->save();

        return $entry->fresh();
    };
    $this->node = fn (string $id, string $type, array $settings = [], array $children = []): array => ['id' => $id, 'type' => $type, 'settings' => $settings, 'style' => [], ...($children === [] ? [] : ['children' => $children])];
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a number setting is saved as a whole number between its bounds', function (): void {
    $page = ($this->make)('page', 'Számok');
    $this->actingAs($this->developer);
    $saved = function (mixed $percent) use ($page): array {
        $this->putJson("/admin/builder/page/{$page->id}", ['blocks' => [($this->node)('prog01', 'progress', ['percent' => $percent])]])->assertOk();

        return $page->fresh()->blocks[0]['settings'];
    };

    expect($saved(250))->toBe(['percent' => 100])
        ->and($saved(-5))->toBe(['percent' => 0])
        ->and($saved('40'))->toBe(['percent' => 40])
        ->and($saved('sok'))->toBe([])
        ->and($saved(12.5))->toBe([])
        ->and($saved(['x' => 1]))->toBe([]);
});

test('a page carries the scripts of the elements on it, and no other', function (): void {
    $page = ($this->make)('page', 'Elemek', ['blocks' => [
        ($this->node)('cnt001', 'counter', ['number_text' => '1 250']),
        ($this->node)('cdn001', 'countdown', ['until' => '2099-01-01 12:00']),
        ($this->node)('mrq001', 'marquee', [], [($this->node)('txt001', 'text', ['text' => 'Egy'])]),
        ($this->node)('map001', 'map', ['address' => 'Pécs, Király utca 5.', 'link_text' => 'Megnyitás a térképen']),
        ($this->node)('toc001', 'toc'),
    ]]);
    $plain = ($this->make)('page', 'Sima', ['blocks' => [($this->node)('hed001', 'heading', ['text' => 'Cím'])]]);
    $marks = ["querySelectorAll('[data-cms-count]')", "querySelectorAll('[data-cms-countdown]')", "querySelectorAll('[data-cms-marquee]')", "closest('[data-cms-map]')", "querySelectorAll('[data-cms-toc]')"];
    $html = (string) $this->get($page->path)->assertOk()->getContent();
    $other = (string) $this->get($plain->path)->assertOk()->getContent();

    foreach ($marks as $mark) {
        expect($html)->toContain($mark)->and($other)->not->toContain($mark);
    }

    // The countdown counts in the time of the site; the map sends nothing before its button.
    expect($html)->toContain('var zone="'.str_replace('/', '\\/', app(Settings::class)->string('site.timezone')).'"')
        ->toContain('data-cms-map="https://www.google.com/maps?q=P%C3%A9cs%2C%20Kir%C3%A1ly%20utca%205.&amp;output=embed"')
        ->not->toContain('<iframe')
        ->and($html)->toContain('<a class="b-map-link" href="https://www.google.com/maps/search/?api=1&amp;query=P%C3%A9cs%2C%20Kir%C3%A1ly%20utca%205.">');

    // The provider of the map is named for the privacy notice.
    expect(collect(app(Disclosures::class)->all()['services'])->firstWhere('name', 'Google Maps'))
        ->toMatchArray(['purpose' => 'Google-térkép megjelenítése; csak a „Térkép betöltése” gombra töltődik be.', 'kept' => 'a szolgáltató szerint']);
});

test('an entry shows the ones before and after it, and who wrote it', function (): void {
    $this->developer->forceFill(['bio' => "Szerkesztő & <író>.\nKávéfüggő."])->save();
    $first = ($this->make)('post', 'Első hír', ['published_at' => now()->subDays(3)]);
    $middle = ($this->make)('post', 'Középső <hír>', ['published_at' => now()->subDays(2)]);
    ($this->make)('post', 'Piszkozat', ['published_at' => now()->subDays(1)->subHour(), 'status' => EntryStatus::Draft]);
    $last = ($this->make)('post', 'Utolsó hír', ['published_at' => now()->subDay()]);
    ($this->make)('type_template', 'Bejegyzés', [
        'fields' => ['kind' => 'single', 'for_type' => 'post'],
        'blocks' => [($this->node)('nav001', 'entry-nav'), ($this->node)('aut001', 'author-box')],
    ]);

    $this->get($middle->path)->assertOk()
        ->assertSee('<nav class="b-entry-nav e-nav001" aria-label="Előző és következő bejegyzés">'
            .'<div class="b-entry-nav-item b-entry-nav-prev"><span class="b-entry-nav-label">Előző</span><a class="b-entry-nav-link" rel="prev" href="'.$first->path.'">Első hír</a></div>'
            .'<div class="b-entry-nav-item b-entry-nav-next"><span class="b-entry-nav-label">Következő</span><a class="b-entry-nav-link" rel="next" href="'.$last->path.'">Utolsó hír</a></div></nav>', false)
        ->assertSee('<div class="b-author-box e-aut001"><p class="b-author-name">Teszt &lt;Elek&gt;</p><p class="b-author-bio">Szerkesztő &amp; &lt;író&gt;.<br>Kávéfüggő.</p></div>', false);
    // The oldest has nothing before it; the draft is nobody's neighbour.
    $this->get($first->path)->assertOk()->assertDontSee('<div class="b-entry-nav-item b-entry-nav-prev">', false)->assertSee('rel="next" href="'.$middle->path.'"', false);
    $this->get($last->path)->assertOk()->assertDontSee('<div class="b-entry-nav-item b-entry-nav-next">', false)->assertSee('rel="prev" href="'.$middle->path.'"', false);
});

test('pages in a tree have no neighbours, and an entry alone shows no empty navigation', function (): void {
    $page = ($this->make)('page', 'Rólunk', ['blocks' => [($this->node)('nav001', 'entry-nav'), ($this->node)('aut001', 'author-box')]]);
    ($this->make)('page', 'Kapcsolat');

    $this->get($page->path)->assertOk()->assertDontSee('<nav class="b-entry-nav', false)->assertDontSee('<div class="b-author-box', false);
});

test('an author writes a few public words in the profile; the stored pages go when they change', function (): void {
    $post = ($this->make)('post', 'Hír');
    ($this->make)('type_template', 'Bejegyzés', ['fields' => ['kind' => 'single', 'for_type' => 'post'], 'blocks' => [($this->node)('aut001', 'author-box')]]);
    $stored = config()->string('cms.page_cache').'/pages'.$post->path.'/index.html';
    $this->get($post->path)->assertOk()->assertSee('<p class="b-author-name">', false)->assertDontSee('<p class="b-author-bio">', false);

    expect(File::exists($stored))->toBeTrue();

    $this->actingAs($this->developer)->patch('/admin/account/profile', ['name' => $this->developer->name, 'email' => $this->developer->email, 'bio' => 'Húsz éve ír.'])->assertSessionHasNoErrors();

    expect($this->developer->fresh()->bio)->toBe('Húsz éve ír.')->and(File::exists($stored))->toBeFalse();

    $this->get('/admin/account/profile')->assertInertia(fn ($inertia) => $inertia->where('bio', 'Húsz éve ír.'));
    auth()->logout();
    $this->get($post->path)->assertOk()->assertSee('<p class="b-author-bio">Húsz éve ír.</p>', false);

    $this->actingAs($this->developer)->patch('/admin/account/profile', ['name' => $this->developer->name, 'email' => $this->developer->email, 'bio' => str_repeat('a', 501)])->assertSessionHasErrors('bio');
});
