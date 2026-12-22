<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Http\RemoteFile;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Media\Models\Media;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    config(['cms.media_path' => $this->storage.'/public-media']);
    File::deleteDirectory(config()->string('cms.page_cache'));
    Http::preventStrayRequests();
    RemoteFile::resolveUsing(fn (string $host): array => ['93.184.216.34']);
    $this->developer = User::factory()->developer()->create();
});

afterEach(function (): void {
    RemoteFile::resolveUsing(null);
    File::deleteDirectory($this->storage);
    File::deleteDirectory(config()->string('cms.page_cache'));
});

test('a YouTube video loads nothing from YouTube before the play button', function (): void {
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Videó', $this->developer);
    app(EntryService::class)->saveBlocks($page, [['id' => 'vid001', 'type' => 'video', 'settings' => ['source' => 'youtube', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Bemutató'], 'style' => []]], $this->developer);
    $page->refresh()->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subMinute()])->save();

    $html = (string) $this->get('/'.$page->refresh()->path)->assertOk()->getContent();

    expect($html)->not->toContain('<iframe')->not->toContain('i.ytimg.com')
        ->toContain('data-cms-video="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"')
        ->toContain('aria-label="Videó lejátszása: Bemutató"')
        // The small script that loads the player on the click.
        ->toContain("closest('[data-cms-video]')");
});

test('the picture of the video comes into the media library, from YouTube or Vimeo only', function (): void {
    ob_start();
    imagejpeg(imagecreatetruecolor(16, 9));
    $jpeg = (string) ob_get_clean();
    Http::fake([
        'i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg' => Http::response('', 404),
        'i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        'vimeo.com/api/oembed.json*' => Http::response(['thumbnail_url' => 'https://evil.example/x.jpg']),
    ]);
    $this->actingAs($this->developer);

    $answer = $this->postJson('/admin/builder-video-poster', ['source' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])->assertOk();
    $media = Media::query()->sole();
    expect($answer->json('id'))->toBe($media->id)->and($media->original_name)->toBe('youtube-dQw4w9WgXcQ.jpg')->and($answer->json("media.{$media->id}.url"))->toBeString();

    // A picture Vimeo says is elsewhere is not fetched.
    $this->postJson('/admin/builder-video-poster', ['source' => 'vimeo', 'url' => 'https://vimeo.com/76979871'])->assertJsonValidationErrors('url');
    $this->postJson('/admin/builder-video-poster', ['source' => 'media', 'url' => 'x'])->assertJsonValidationErrors('source');

    $role = Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['content.view']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]))->postJson('/admin/builder-video-poster', ['source' => 'youtube', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertForbidden();
});
