<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $developer = User::factory()->developer()->create();
    $this->page = fn (array $blocks): Entry => tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Rólunk & mi', $developer),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'slug' => 'rolunk', 'path' => '/rolunk', 'blocks' => $blocks])->save(),
    );
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('the profiles are saved in order, only https addresses of known networks', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put('/admin/site/social', ['profiles' => [['network' => 'myspace', 'url' => 'https://myspace.com/x']]])->assertSessionHasErrors('profiles.0.network');
    $this->actingAs($admin)->put('/admin/site/social', ['profiles' => [['network' => 'facebook', 'url' => 'javascript:alert(1)']]])->assertSessionHasErrors('profiles.0.url');
    $this->actingAs($admin)->put('/admin/site/social', ['profiles' => [
        ['network' => 'instagram', 'url' => 'https://instagram.com/pelda'],
        ['network' => 'facebook', 'url' => 'https://facebook.com/pelda'],
    ]])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('social.profiles'))->toBe([
        ['network' => 'instagram', 'url' => 'https://instagram.com/pelda'],
        ['network' => 'facebook', 'url' => 'https://facebook.com/pelda'],
    ]);
});

test('the social icons element and schema.org show the profiles, without anything from outside', function (): void {
    app(Settings::class)->set(['social.profiles' => [['network' => 'linkedin', 'url' => 'https://www.linkedin.com/company/pelda'], ['network' => 'youtube', 'url' => 'https://youtube.com/@pelda']]]);
    ($this->page)([['id' => 'soc01', 'type' => 'social', 'settings' => [], 'children' => []]]);

    $html = $this->get('/rolunk')->assertOk()->getContent();

    expect($html)
        ->toContain('<a class="b-social-link" href="https://www.linkedin.com/company/pelda" target="_blank" rel="noopener me"><svg class="b-social-icon"')
        ->toContain('<span class="b-social-name">YouTube</span>')
        ->toContain('"sameAs":["https://www.linkedin.com/company/pelda","https://youtube.com/@pelda"]')
        ->not->toContain('<img');
});

test('the share element links to the page itself, encoded, with the copy script only where it is used', function (): void {
    ($this->page)([['id' => 'shr01', 'type' => 'share', 'settings' => ['x' => false], 'children' => []]]);
    $url = rawurlencode(url('/rolunk'));

    $html = $this->get('/rolunk')->assertOk()->getContent();

    expect($html)
        ->toContain('href="https://www.facebook.com/sharer/sharer.php?u='.$url.'"')
        ->toContain('href="mailto:?subject=R%C3%B3lunk%20%26%20mi&amp;body='.$url.'"')
        ->not->toContain('x.com/intent')
        ->toContain('data-cms-share-copy data-copied="Link kimásolva"')
        ->toContain("closest('[data-cms-share-copy]')");

    Entry::query()->first()?->forceFill(['blocks' => [['id' => 'txt01', 'type' => 'text', 'settings' => ['text' => 'Szia'], 'children' => []]]])->save();
    File::deleteDirectory(config()->string('cms.page_cache'));
    expect($this->get('/rolunk')->getContent())->not->toContain('data-cms-share-copy');
});

test('only those who may change the settings reach the profiles', function (): void {
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $nobody = User::factory()->role('semmi')->create();

    $this->actingAs($nobody)->get('/admin/site/social')->assertForbidden();
    $this->actingAs($nobody)->put('/admin/site/social', ['profiles' => []])->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/admin/site/social')->assertForbidden();
});
