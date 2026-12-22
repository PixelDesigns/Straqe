<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    $this->root = $this->storage.'/public-media';
    config(['cms.media_path' => $this->root]);
    $this->developer = User::factory()->developer()->create();
    $this->actingAs($this->developer);
    $this->upload = function (string $name, string $contents, array $extra = []): Media {
        $token = $this->postJson('/admin/media/uploads', ['name' => $name, 'size' => strlen($contents), ...$extra])->assertOk()->json('token');
        $this->call('POST', "/admin/media/uploads/{$token}?offset=0", server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], content: $contents)->assertOk();

        return Media::query()->findOrFail($this->postJson("/admin/media/uploads/{$token}/finish")->assertOk()->json('media.id'));
    };
    $this->pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
});

afterEach(fn () => File::deleteDirectory($this->storage));

test('a protected folder keeps its files outside the public folder, at the same address', function (): void {
    $folder = MediaFolder::query()->forceCreate(['name' => 'Ügyfélanyagok']);
    $inside = MediaFolder::query()->forceCreate(['name' => 'Szerződések', 'parent_id' => $folder->id]);
    $file = ($this->upload)('szerzodes.pdf', $this->pdf, ['folder_id' => $inside->id]);
    $public = $this->root.'/'.$file->path;
    expect(is_file($public))->toBeTrue();

    $this->putJson("/admin/media/folders/{$folder->id}/protect", ['protected' => true])->assertOk()
        ->assertJsonPath('folders.1.locked', true);
    $file->refresh();
    expect($file->protected)->toBeTrue()
        ->and(is_file($public))->toBeFalse()
        ->and(is_file($this->storage.'/app/private/protected-media/'.$file->path))->toBeTrue();

    // Signed in: the file. Signed out: nothing, as if it were not there.
    $this->get('/media/'.$file->path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    auth()->logout();
    $this->get('/media/'.$file->path)->assertNotFound();

    // A share link works until it expires.
    $link = URL::temporarySignedRoute('media.private', now()->addDay(), ['path' => $file->path]);
    $this->get($link)->assertOk();
    $this->travel(2)->days();
    $this->get($link)->assertNotFound();
    $this->travelBack();

    // Back to public: the file is in the public folder again.
    $this->actingAs($this->developer)->putJson("/admin/media/folders/{$folder->id}/protect", ['protected' => false])->assertOk();
    expect($file->fresh()->protected)->toBeFalse()->and(is_file($public))->toBeTrue();
});

test('a file moved into a protected folder is protected, a new upload too; deleting removes the hidden file', function (): void {
    $folder = MediaFolder::query()->forceCreate(['name' => 'Belső', 'protected' => true]);
    $loose = ($this->upload)('a.pdf', $this->pdf);
    $this->postJson('/admin/media/move', ['ids' => [$loose->id], 'folder_id' => $folder->id])->assertOk();
    expect($loose->fresh()->protected)->toBeTrue();

    $direct = ($this->upload)('b.pdf', $this->pdf."%b\n", ['folder_id' => $folder->id]);
    $hidden = $this->storage.'/app/private/protected-media/'.$direct->path;
    expect($direct->protected)->toBeTrue()->and(is_file($hidden))->toBeTrue();

    $this->deleteJson("/admin/media/{$direct->id}")->assertOk();
    expect(is_file($hidden))->toBeFalse();
});

test('a share link is made only for a protected file, by those who may edit', function (): void {
    $folder = MediaFolder::query()->forceCreate(['name' => 'Belső', 'protected' => true]);
    $file = ($this->upload)('a.pdf', $this->pdf, ['folder_id' => $folder->id]);
    $open = ($this->upload)('nyilvanos.pdf', $this->pdf."%c\n");

    $url = $this->postJson("/admin/media/{$file->id}/share", ['days' => 7])->assertOk()->json('url');
    expect($url)->toContain('/media/'.$file->path)->toContain('signature=')
        ->and(DB::table('activity_log')->where('action', 'media.shared')->exists())->toBeTrue();
    $this->postJson("/admin/media/{$open->id}/share", ['days' => 7])->assertStatus(422);
    $this->postJson("/admin/media/{$file->id}/share", ['days' => 365])->assertStatus(422);

    Role::query()->forceCreate(['key' => 'nezo', 'name' => 'Néző', 'capabilities' => ['media.view'], 'requires_two_factor' => false]);
    $this->actingAs(User::factory()->role('nezo')->create())->postJson("/admin/media/{$file->id}/share", ['days' => 7])->assertForbidden();
    $this->actingAs(User::factory()->role('nezo')->create())->putJson("/admin/media/folders/{$folder->id}/protect", ['protected' => false])->assertForbidden();
});

test('the library can show only the files used nowhere', function (): void {
    $used = ($this->upload)('hasznalt.pdf', $this->pdf);
    $unused = ($this->upload)('felesleges.pdf', $this->pdf."%d\n");
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Oldal', $this->developer);
    DB::table('media_usages')->insert(['media_id' => $used->id, 'entry_id' => $entry->id, 'field_key' => 'blocks']);

    $ids = $this->getJson('/admin/media/browse?unused=1')->assertOk()->json('items.*.id');
    expect($ids)->toBe([$unused->id]);
});
