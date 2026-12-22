<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Core\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
    $this->new = fn (string $type = 'page') => basename((string) $this->post("/admin/content/{$type}")->assertRedirect()->headers->get('Location'));
    $this->all = fn (): int => Entry::query()->withoutGlobalScope(Entry::SAVED)->count();
    $this->values = ['slug' => '', 'fields' => [], 'terms' => [], 'status' => 'draft'];
});

test('"New" opens the editor at once, and nobody sees it until it is saved', function (): void {
    $id = ($this->new)('post');
    $page = $this->get("/admin/content/post/{$id}")->assertOk();

    expect($page->inertiaProps('isNew'))->toBeTrue()->and($page->inertiaProps('entry')['values']['title'])->toBe('')
        ->and($this->get('/admin/content/post')->inertiaProps('entries')['total'])->toBe(0)
        ->and($this->getJson('/admin/content-lookup?types[]=post')->json('entries'))->toBe([]);
    $this->get("/admin/builder/page/{$id}")->assertNotFound();

    // Without a title it is not saved, and stays what it was.
    $this->put("/admin/content/post/{$id}", [...$this->values, 'title' => ''])->assertSessionHasErrors('title');
    expect(Entry::query()->count())->toBe(0);

    $this->put("/admin/content/post/{$id}", [...$this->values, 'title' => 'Első bejegyzés', 'status' => 'published'])->assertSessionHasNoErrors();
    expect(Entry::query()->sole())->toMatchArray(['id' => $id, 'title' => 'Első bejegyzés', 'path' => '/blog/elso-bejegyzes', 'is_new' => false])
        ->and($this->get("/admin/content/post/{$id}")->inertiaProps('isNew'))->toBeFalse();
    $this->get('/blog/elso-bejegyzes')->assertOk();
});

test('an autosaved one is a draft from then on', function (): void {
    $id = ($this->new)();
    $this->postJson("/admin/content/page/{$id}/autosave", [...$this->values, 'title' => 'Félbehagyott'])->assertOk();

    expect(Entry::query()->sole())->toMatchArray(['title' => 'Félbehagyott', 'path' => '/felbehagyott'])
        ->and($this->get("/admin/content/page/{$id}")->inertiaProps('autosave')['values']['title'])->toBe('Félbehagyott');
});

test('what was left unsaved goes, except what is open in another tab', function (): void {
    $open = ($this->new)();
    $this->get("/admin/content/page/{$open}")->assertOk(); // Locked by the editor.
    $left = ($this->new)();
    $this->get("/admin/content/page/{$left}");
    $this->postJson("/admin/content/page/{$left}/unlock")->assertOk();

    $next = ($this->new)();
    expect(($this->all)())->toBe(2);
    $this->get("/admin/content/page/{$open}")->assertOk();
    $this->get("/admin/content/page/{$left}")->assertNotFound();

    $this->travel(2)->days();
    expect(app(EntryService::class)->deleteUnsaved())->toBe(2)->and(($this->all)())->toBe(0);
});

test('two new ones do not get in each other\'s way', function (): void {
    $first = ($this->new)();
    $this->get("/admin/content/page/{$first}");
    $second = ($this->new)();

    foreach ([$first, $second] as $id) {
        $this->put("/admin/content/page/{$id}", [...$this->values, 'title' => 'Kapcsolat'])->assertSessionHasNoErrors();
    }

    expect(Entry::query()->orderBy('sort_order')->pluck('path')->all())->toBe(['/kapcsolat', '/kapcsolat-2']);
});

test('only who may create gets a new one', function (): void {
    $this->actingAs(User::factory()->role('editor')->create())->post('/admin/content/type_template')->assertForbidden();
    expect(($this->all)())->toBe(0);
});
