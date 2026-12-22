<?php

declare(strict_types=1);

use App\Api\ApiKey;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Content\Terms\TermService;
use App\Core\Models\Role;
use App\Core\Models\User;

beforeEach(function (): void {
    $this->developer = User::factory()->developer()->create();
    [, $this->key] = ApiKey::issue('Mobilapp', $this->developer->id);
    $this->make = fn (string $type, string $title, array $changes = []): Entry => tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type($type), $title, $this->developer),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), ...$changes])->save(),
    )->fresh();
    $this->api = fn (string $uri, ?string $key = null) => $this->getJson('/api/v1/'.$uri, ['Authorization' => 'Bearer '.($key ?? $this->key)]);
});

test('without a valid key the API does not answer; the key is kept only as a hash', function (): void {
    $this->getJson('/api/v1/entries')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
    ($this->api)('entries', 'cms_rossz')->assertUnauthorized();
    $this->getJson('/api/v1/entries', ['X-Api-Key' => $this->key])->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');

    $stored = ApiKey::query()->sole();
    expect($stored->hash)->toBe(hash('sha256', $this->key))->and($stored->prefix)->toBe(substr($this->key, 0, 10))
        ->and(ApiKey::query()->where('hash', $this->key)->exists())->toBeFalse()
        ->and($stored->last_used_at)->not->toBeNull();
});

test('only what visitors may see is listed, newest first, with filters', function (): void {
    $category = app(TermService::class)->save(null, app(SchemaRepository::class)->get()->taxonomy('category'), 'Hírek', 'hirek', null, null, []);
    ($this->make)('post', 'Régi hír', ['published_at' => now()->subDays(3)])->terms()->attach($category->id);
    ($this->make)('post', 'Friss hír');
    ($this->make)('post', 'Piszkozat', ['status' => EntryStatus::Draft]);
    ($this->make)('post', 'Jelszavas', ['password' => bcrypt('titok')]);
    ($this->make)('post', 'Holnapi', ['published_at' => now()->addDay()]);
    ($this->make)('page', 'Rólunk');

    expect(($this->api)('entries?type=post')->assertOk()->json('data.*.title'))->toBe(['Friss hír', 'Régi hír'])
        ->and(($this->api)('entries?type=post&taxonomy=category&term=hirek')->json('data.*.title'))->toBe(['Régi hír'])
        ->and(($this->api)('entries?type=post&order=oldest&per_page=1')->json('meta'))->toMatchArray(['total' => 2, 'per_page' => 1, 'last_page' => 2])
        ->and(($this->api)('entries')->json('meta.total'))->toBe(3);
    ($this->api)('entries?type=nincs')->assertNotFound();
    expect(($this->api)('terms?taxonomy=category')->json('data.0'))->toMatchArray(['name' => 'Hírek', 'slug' => 'hirek']);
});

test('an entry comes whole: fields, terms, SEO and its content drawn as on the page', function (): void {
    $post = ($this->make)('page', 'Első oldal', ['seo' => ['description' => 'Rövid leírás'], 'blocks' => [['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => 'Szia <b>világ</b>'], 'style' => ['base' => ['color' => 'red']]]]]);
    $draft = ($this->make)('post', 'Rejtett', ['status' => EntryStatus::Draft]);

    $data = ($this->api)('entries/'.$post->id)->assertOk()->json('data');
    expect($data)->toMatchArray(['id' => $post->id, 'type' => 'page', 'title' => 'Első oldal', 'excerpt' => 'Rövid leírás'])
        ->and($data['url'])->toBe(url((string) $post->path))
        ->and($data['seo']['description'])->toBe('Rövid leírás')
        ->and($data['content']['html'])->toContain('Szia &lt;b&gt;világ&lt;/b&gt;')
        ->and($data['content']['css'])->toContain('color:red')
        ->and($data)->toHaveKeys(['fields', 'terms', 'translations']);
    // A blog post without a template gets the default look.
    expect(($this->api)('entries/'.($this->make)('post', 'Blog')->id)->json('data.content.html'))->toContain('<article class="cms-default">');

    ($this->api)('entries/'.$draft->id)->assertNotFound();
    expect(($this->api)('path?path='.rawurlencode((string) $post->path))->assertOk()->json('data.id'))->toBe($post->id);
    ($this->api)('path?path=/nincs-ilyen')->assertNotFound();
});

test('too many requests with one key wait a minute', function (): void {
    for ($i = 0; $i < 120; $i++) {
        ($this->api)('types');
    }

    ($this->api)('types')->assertStatus(429)->assertHeader('Retry-After');
});

test('keys are made and revoked by those with the right; the key shows once', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post('/admin/site/api', ['name' => 'Partneroldal'])->assertRedirect()->assertInertiaFlash('apiKey');
    $made = ApiKey::query()->where('name', 'Partneroldal')->sole();
    $this->actingAs($admin)->get('/admin/site/api')->assertOk()->assertDontSee($made->hash);

    $this->actingAs($admin)->delete('/admin/site/api/'.$made->id)->assertRedirect();
    expect(ApiKey::query()->whereKey($made->id)->exists())->toBeFalse();

    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    foreach ([User::factory()->role('semmi')->create(), User::factory()->create()] as $user) {
        $this->actingAs($user)->get('/admin/site/api')->assertForbidden();
        $this->actingAs($user)->post('/admin/site/api', ['name' => 'X'])->assertForbidden();
    }
});
