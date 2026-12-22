<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Fields\RichtextField;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Media\Images\ImageProcessor;
use App\Media\Images\MediaConfig;
use App\Media\Images\MemoryBudget;
use App\Media\Library\MediaStorage;
use App\Media\Models\Media;
use App\Media\Models\MediaFolder;
use App\Media\Models\MediaStatus;
use App\Media\Uploads\ChunkedUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    // Uploads and waiting images go to storage/: a temporary one keeps the real one clean.
    $this->storage = storage_path('framework/testing/storage-'.uniqid());
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
    $this->root = $this->storage.'/public-media';
    config(['cms.media_path' => $this->root]);
    $this->developer = User::factory()->developer()->create();
    $this->editor = User::factory()->create();
    $this->actingAs($this->developer);

    // Like the browser: start, the parts with their offsets, finish.
    $this->upload = function (string $name, string $contents, array $extra = []): TestResponse {
        $start = $this->postJson('/admin/media/uploads', ['name' => $name, 'size' => strlen($contents), ...$extra]);

        if ($start->status() !== 200) {
            return $start;
        }

        $token = $start->json('token');

        foreach (str_split($contents, ChunkedUpload::CHUNK_BYTES) as $index => $chunk) {
            $part = ($this->chunk)($token, $index * ChunkedUpload::CHUNK_BYTES, $chunk);

            if ($part->status() !== 200) {
                return $part;
            }
        }

        return $this->postJson("/admin/media/uploads/{$token}/finish");
    };
    $this->chunk = fn (string $token, int $offset, string $chunk): TestResponse => $this->call(
        'POST',
        "/admin/media/uploads/{$token}?offset={$offset}",
        server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'],
        content: $chunk,
    );
    $this->media = fn (TestResponse $response): Media => Media::query()->findOrFail($response->assertOk()->json('media.id'));
    // Only what a test looks at, so the images are quick to make.
    $this->sizes = function (array $config): void {
        $file = $this->storage.'/media.json';
        File::put($file, json_encode($config));
        app()->instance(MediaConfig::class, new MediaConfig($file));
        app()->forgetInstance(ImageProcessor::class);
    };
});

afterEach(function (): void {
    File::deleteDirectory($this->storage);
});

function testJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);

    // Left half red, right half blue: shows how an image was turned or cropped.
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 220, 30, 30));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, (int) imagecolorallocate($image, 30, 30, 220));
    ob_start();
    imagejpeg($image, null, 85);

    return (string) ob_get_clean();
}

/** A JPEG with camera data: the orientation, and a description standing in for the GPS position. */
function testJpegWithExif(int $width, int $height, int $orientation): string
{
    $secret = "GPS-SECRET 47.4979,19.0402\0";
    $tiff = "MM\x00\x2A\x00\x00\x00\x08"
        ."\x00\x02"
        ."\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00"
        ."\x01\x0E\x00\x02".pack('N', strlen($secret)).pack('N', 38)
        ."\x00\x00\x00\x00"
        .$secret;
    $payload = "Exif\x00\x00".$tiff;

    return "\xFF\xD8\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr(testJpeg($width, $height), 2);
}

function testPng(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

// --- Uploading --------------------------------------------------------------------

test('a file larger than the upload limit arrives in parts', function (): void {
    $pdf = "%PDF-1.4\n".str_repeat("% filler line for the test\n", 200_000);
    expect(strlen($pdf))->toBeGreaterThan(2 * ChunkedUpload::CHUNK_BYTES);

    $media = ($this->media)(($this->upload)('Árlista 2027 (végleges).PDF', $pdf, ['folder_id' => null]));

    expect($media->path)->toBe(now()->format('Y/m').'/arlista-2027-vegleges.pdf')
        ->and($media->kind->value)->toBe('document')
        ->and($media->status)->toBe(MediaStatus::Ready)
        ->and($media->uploaded_by)->toBe($this->developer->id)
        ->and(file_get_contents($this->root.'/'.$media->path))->toBe($pdf)
        ->and(app(MediaStorage::class)->isProtected())->toBeTrue();
});

test('a part sent again is accepted once, a part out of order is refused', function (): void {
    $pdf = "%PDF-1.4\n".str_repeat('x', ChunkedUpload::CHUNK_BYTES + 100);
    $token = $this->postJson('/admin/media/uploads', ['name' => 'a.pdf', 'size' => strlen($pdf)])->json('token');
    $first = substr($pdf, 0, ChunkedUpload::CHUNK_BYTES);

    ($this->chunk)($token, 0, $first)->assertOk()->assertJson(['received' => ChunkedUpload::CHUNK_BYTES]);
    // The answer was lost, the browser tries again.
    ($this->chunk)($token, 0, $first)->assertOk()->assertJson(['received' => ChunkedUpload::CHUNK_BYTES]);
    ($this->chunk)($token, 5, 'abc')->assertStatus(422);
    $this->postJson("/admin/media/uploads/{$token}/finish")->assertStatus(422);
    ($this->chunk)($token, ChunkedUpload::CHUNK_BYTES, substr($pdf, ChunkedUpload::CHUNK_BYTES))->assertOk();
    $this->postJson("/admin/media/uploads/{$token}/finish")->assertOk();
});

test('somebody else cannot continue an upload', function (): void {
    $token = $this->postJson('/admin/media/uploads', ['name' => 'a.pdf', 'size' => 10])->json('token');

    $this->actingAs($this->editor);
    ($this->chunk)($token, 0, '%PDF-1.4 x')->assertStatus(422);
});

test('the type and the size are checked before the first byte', function (): void {
    $this->postJson('/admin/media/uploads', ['name' => 'shell.php', 'size' => 10])->assertStatus(422)->assertJsonPath('message', fn (string $message) => str_contains($message, 'shell.php'));
    $this->postJson('/admin/media/uploads', ['name' => 'archive.zip', 'size' => 10])->assertStatus(422);
    $this->postJson('/admin/media/uploads', ['name' => 'big.pdf', 'size' => 65 * 1024 * 1024])->assertStatus(422);

    app(Settings::class)->set(['media.allowed_types' => ['zip'], 'media.max_upload_mb' => 100]);
    $this->postJson('/admin/media/uploads', ['name' => 'archive.zip', 'size' => 10])->assertOk();
    $this->postJson('/admin/media/uploads', ['name' => 'big.pdf', 'size' => 65 * 1024 * 1024])->assertStatus(422);
});

test('a renamed script is refused by its content, and dots cannot sneak in an extension', function (): void {
    ($this->upload)('shell.jpg', "<?php system(\$_GET['c']); ?>")->assertStatus(422);
    ($this->upload)('shell.pdf', "<?php echo 1; ?>\n%PDF-1.4")->assertStatus(422);
    ($this->upload)('photo.png', testJpeg(20, 20))->assertStatus(422);

    $media = ($this->media)(($this->upload)('kep.php.jpg', testJpeg(20, 20)));

    expect($media->filename)->toBe('kep-php.jpg');
});

test('scripts never run in the media folder', function (): void {
    app(MediaStorage::class)->prepare();
    $rules = (string) file_get_contents($this->root.'/.htaccess');

    expect($rules)->toContain('php_flag engine off')
        ->toContain('Require all denied')
        ->toContain('phar')
        ->toContain('-ExecCGI')
        ->toContain("default-src 'none'");
});

test('two images never share a name, whatever their format, nor the name of a size or of a deleted one', function (): void {
    ($this->sizes)(['formats' => ['webp'], 'sizes' => ['small' => ['width' => 300]]]);
    $logo = ($this->media)(($this->upload)('logo.jpg', testJpeg(600, 300)));
    $image = imagecreatetruecolor(600, 300);
    ob_start();
    imagepng($image);
    $other = ($this->media)(($this->upload)('logo.png', (string) ob_get_clean()));
    $sized = ($this->media)(($this->upload)('logo-300x150.jpg', testJpeg(610, 300)));

    expect($logo->filename)->toBe('logo.jpg')
        ->and($other->filename)->toBe('logo-2.png')
        ->and($sized->filename)->toBe('logo-300-150.jpg');

    $this->delete("/admin/media/{$sized->id}")->assertSuccessful();
    expect(($this->media)(($this->upload)('logo-300x150.jpg', testJpeg(620, 300)))->filename)->toBe('logo-300-150-2.jpg');
});

test('the same file is not stored twice', function (): void {
    $first = ($this->upload)('a.pdf', "%PDF-1.4\nsame")->assertJson(['duplicate' => false]);
    $second = ($this->upload)('b.pdf', "%PDF-1.4\nsame")->assertJson(['duplicate' => true]);

    expect($second->json('media.id'))->toBe($first->json('media.id'))
        ->and(Media::query()->count())->toBe(1);
});

test('SVG is for developers only, and loses everything that could run', function (): void {
    $svg = <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 120 60" onload="alert(1)">
          <script>alert(2)</script>
          <style>@import url(https://evil.test/x.css); rect { fill: red }</style>
          <rect width="10" height="10" fill="url(#g)" style="fill: url(https://evil.test/a)"/>
          <a xlink:href="javascript:alert(3)"><circle r="4" onclick="alert(4)"/></a>
          <use href="https://evil.test/sprite.svg#x"/>
          <use href="#g"/>
          <foreignObject><iframe src="https://evil.test"/></foreignObject>
          <animate attributeName="href" to="javascript:alert(5)"/>
          <image href="data:image/svg+xml;base64,PHN2Zy8+"/>
          <path d="M0 0L10 10" stroke="black"/>
        </svg>
        SVG;

    $this->actingAs($this->editor);
    ($this->upload)('logo.svg', $svg)->assertStatus(422)->assertJsonPath('message', __('media.errors.developer_only'));

    $this->actingAs($this->developer);
    $media = ($this->media)(($this->upload)('logo.svg', $svg));
    $clean = (string) file_get_contents($this->root.'/'.$media->path);

    expect($clean)->not->toContain('alert')
        ->not->toContain('evil.test')
        ->not->toContain('<script')
        ->not->toContain('foreignObject')
        ->not->toContain('<style')
        ->not->toContain('data:image/svg')
        ->toContain('<path d="M0 0L10 10" stroke="black"/>')
        ->toContain('<use href="#g"/>')
        ->and([$media->width, $media->height])->toBe([120, 60]);

    ($this->upload)('page.svg', '<html><body>no</body></html>')->assertStatus(422);
    ($this->upload)('bomb.svg', '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaa">]><svg xmlns="http://www.w3.org/2000/svg">&a;</svg>')->assertStatus(422);
});

test('fonts are for developers, and have to be fonts', function (): void {
    $woff2 = "wOF2\x00\x01\x00\x00".str_repeat("\x00", 64);

    $this->actingAs($this->editor);
    ($this->upload)('Inter.woff2', $woff2)->assertStatus(422)->assertJsonPath('message', __('media.errors.developer_only'));

    $this->actingAs($this->developer);
    ($this->upload)('valami.woff2', '<?php echo 1;')->assertStatus(422);
    expect(($this->media)(($this->upload)('Inter.woff2', $woff2))->kind->value)->toBe('font');
});

// --- Images -------------------------------------------------------------------------

test('an image gets its sizes in the original format and in WebP', function (): void {
    ($this->sizes)(['formats' => ['webp'], 'sizes' => ['thumbnail' => ['width' => 100, 'height' => 100, 'crop' => true], 'small' => ['width' => 300], 'huge' => ['width' => 5000]]]);

    $media = ($this->media)(($this->upload)('Fotó.jpg', testJpeg(800, 400)));
    $sizes = $media->variants['sizes'];

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and(array_keys($sizes))->toEqualCanonicalizing(['thumbnail', 'small', 'full'])
        ->and($sizes['full']['files'])->toBe(['webp' => str_replace('.jpg', '.webp', $media->path)])
        ->and($this->getJson("/admin/media/{$media->id}")->json('variants.full.width'))->toBe(800)
        ->and($sizes['small'])->toMatchArray(['width' => 300, 'height' => 150])
        ->and($sizes['thumbnail'])->toMatchArray(['width' => 100, 'height' => 100])
        ->and($sizes['small']['files'])->toBe(['jpg' => str_replace('.jpg', '-300x150.jpg', $media->path), 'webp' => str_replace('.jpg', '-300x150.webp', $media->path)])
        ->and(getimagesize($this->root.'/'.$sizes['small']['files']['webp'])['mime'])->toBe('image/webp')
        ->and($this->getJson("/admin/media/{$media->id}")->assertOk()->json('thumb'))->toBe('/media/'.$sizes['thumbnail']['files']['jpg']);
});

test('the camera data goes, the photo still stands the right way', function (): void {
    ($this->sizes)(['formats' => [], 'sizes' => ['thumbnail' => ['width' => 50, 'height' => 50, 'crop' => true]]]);

    // Taken upright: stored 400 × 200 with "turn by 90°".
    $media = ($this->media)(($this->upload)('telefon.jpg', testJpegWithExif(400, 200, 6)));
    $original = (string) file_get_contents($this->root.'/'.$media->path);

    expect($original)->not->toContain('GPS-SECRET')
        ->and(exif_read_data($this->root.'/'.$media->path)['Orientation'] ?? null)->toBe(6)
        ->and([$media->width, $media->height])->toBe([200, 400])
        ->and((string) file_get_contents($this->root.'/'.$media->variants['sizes']['thumbnail']['files']['jpg']))->not->toContain('GPS-SECRET');
});

test('a large image is made smaller, cleaned and turned', function (): void {
    ($this->sizes)(['max_dimension' => 1000, 'formats' => [], 'sizes' => ['thumbnail' => ['width' => 50, 'height' => 50, 'crop' => true]]]);

    $media = ($this->media)(($this->upload)('nagy.jpg', testJpegWithExif(1600, 1200, 6)));
    $stored = $this->root.'/'.$media->path;

    expect(array_slice((array) getimagesize($stored), 0, 2))->toBe([750, 1000])
        ->and([$media->width, $media->height])->toBe([750, 1000])
        ->and(file_get_contents($stored))->not->toContain('GPS-SECRET')
        ->and(@exif_read_data($stored)['Orientation'] ?? 1)->toBe(1)
        ->and($media->status)->toBe(MediaStatus::Ready);
});

test('an image too large for the memory stays usable as it is, without its camera data', function (): void {
    ($this->sizes)(['max_dimension' => 500, 'formats' => [], 'sizes' => ['thumbnail' => ['width' => 50, 'height' => 50, 'crop' => true]]]);
    app()->instance(MemoryBudget::class, new class extends MemoryBudget
    {
        public function canAfford(int $bytes): bool
        {
            return false;
        }

        public function raiseFor(int $bytes): bool
        {
            return false;
        }
    });
    app()->forgetInstance(ImageProcessor::class);

    $media = ($this->media)(($this->upload)('ora-nagy.jpg', testJpegWithExif(800, 600, 1)));

    expect($media->status)->toBe(MediaStatus::Limited)
        ->and($media->variants['note'])->toBe('too_large')
        ->and(is_file($this->root.'/'.$media->path))->toBeTrue()
        ->and(file_get_contents($this->root.'/'.$media->path))->not->toContain('GPS-SECRET')
        ->and($this->getJson("/admin/media/{$media->id}")->json('note'))->toBe('too_large');
});

test('a waiting image is shown from private, and only to those who may see the library', function (): void {
    $media = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\nx"));
    $this->get("/admin/media/{$media->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $this->actingAs(User::factory()->role('semmi')->create());
    $this->get("/admin/media/{$media->id}/file")->assertForbidden();
});

test('moving the focal point crops the cropped sizes again', function (): void {
    ($this->sizes)(['formats' => [], 'sizes' => ['thumbnail' => ['width' => 100, 'height' => 100, 'crop' => true], 'small' => ['width' => 300]]]);
    $media = ($this->media)(($this->upload)('ket-szin.jpg', testJpeg(800, 400)));
    $small = $media->variants['sizes']['small']['files']['jpg'];
    $color = function (Media $media): int {
        $thumb = imagecreatefromjpeg($this->root.'/'.$media->refresh()->variants['sizes']['thumbnail']['files']['jpg']);

        return imagecolorat($thumb, 50, 50) & 0xFF;
    };

    // In the middle, the left half is red, the right half blue.
    $this->putJson("/admin/media/{$media->id}", ['focal' => [0.1, 0.5]])->assertOk();
    expect($color($media))->toBeLessThan(100);

    $this->putJson("/admin/media/{$media->id}", ['focal' => [0.9, 0.5]])->assertOk()->assertJsonPath('focal', [0.9, 0.5]);
    expect($color($media))->toBeGreaterThan(150)
        // Only the cropped size was made again.
        ->and($media->variants['sizes']['small']['files']['jpg'])->toBe($small)
        ->and($media->status)->toBe(MediaStatus::Ready);
});

test('crop boxes stay inside the image around the focal point', function (array $arguments, array $box): void {
    expect(ImageProcessor::cropBox(...$arguments))->toBe($box);
})->with([
    'centre of a wide image' => [[800, 400, 100, 100, 0.5, 0.5], [400, 400, 200, 0]],
    'left edge' => [[800, 400, 100, 100, 0.0, 0.5], [400, 400, 0, 0]],
    'right edge' => [[800, 400, 100, 100, 1.0, 0.5], [400, 400, 400, 0]],
    'tall image, low focus' => [[400, 800, 200, 100, 0.5, 0.9], [400, 200, 0, 600]],
]);

// --- Details, replacing, deleting -------------------------------------------------

test('alt text, title and caption are kept per language and found by the search', function (): void {
    $media = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\nx"));

    $this->putJson("/admin/media/{$media->id}", ['alt' => 'Budapest látképe', 'title' => 'Panoráma', 'caption' => ''])
        ->assertOk()
        ->assertJson(['alt' => 'Budapest látképe', 'title' => 'Panoráma', 'caption' => '']);

    expect($media->refresh()->alt)->toBe(['hu' => 'Budapest látképe'])
        ->and($this->get('/admin/media?q=látkép')->inertiaProps('page.total'))->toBe(1)
        ->and($this->get('/admin/media?q=nincs+ilyen')->inertiaProps('page.total'))->toBe(0)
        ->and($this->get('/admin/media?kind=image')->inertiaProps('page.total'))->toBe(0);
});

test('a replaced file keeps its id and its data, the old file goes', function (): void {
    $media = ($this->media)(($this->upload)('regi.pdf', "%PDF-1.4\nold"));
    $this->putJson("/admin/media/{$media->id}", ['alt' => 'Leírás'])->assertOk();
    $oldPath = $this->root.'/'.$media->path;

    ($this->upload)('uj.pdf', "%PDF-1.4\nnew", ['replace' => $media->id])->assertOk()->assertJsonPath('media.id', $media->id);
    ($this->upload)('kep.jpg', testJpeg(10, 10), ['replace' => $media->id])->assertStatus(422);

    $media->refresh();
    expect($media->filename)->toBe('uj.pdf')
        ->and($media->alt)->toBe(['hu' => 'Leírás'])
        ->and(is_file($oldPath))->toBeFalse()
        ->and(file_get_contents($this->root.'/'.$media->path))->toBe("%PDF-1.4\nnew");
});

test('fields and rich text record where a file is used, deleting it needs a confirmation', function (): void {
    $image = ($this->media)(($this->upload)('kep.png', testPng(20, 20)));
    $pdf = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\nx"));
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('referencia'), 'Projekt', $this->developer);

    $this->put("/admin/content/referencia/{$entry->id}", [
        'title' => 'Projekt', 'slug' => 'projekt', 'parent_id' => null, 'status' => 'draft', 'published_at' => null, 'terms' => [],
        'fields' => [
            // A PDF is not an image: it is dropped from the gallery.
            'galeria' => [$image->id, $pdf->id],
            'leiras' => "<p>Szöveg</p><img src=\"/media/x.png\" data-media-id=\"{$pdf->id}\" alt=\"\"><img src=\"https://evil.test/x.png\">",
        ],
    ])->assertSessionHasNoErrors();

    expect($entry->refresh()->fields['galeria'])->toBe([$image->id])
        ->and($entry->fields['leiras'])->not->toContain('evil.test')
        ->and(DB::table('media_usages')->orderBy('field_key')->get(['media_id', 'field_key'])->map(fn ($row): array => (array) $row)->all())->toBe([
            ['media_id' => $image->id, 'field_key' => 'galeria'],
            ['media_id' => $pdf->id, 'field_key' => 'leiras'],
        ])
        ->and($this->getJson("/admin/media/{$image->id}")->json('usages'))->toMatchArray([[
            'id' => $entry->id, 'title' => 'Projekt', 'type' => 'referencia', 'type_label' => 'Referencia', 'status' => 'draft', 'fields' => ['Galéria'],
            'url' => "/admin/content/referencia/{$entry->id}",
        ]]);

    $this->deleteJson("/admin/media/{$image->id}")->assertStatus(409)->assertJsonCount(1, 'usages');
    $this->deleteJson("/admin/media/{$image->id}", ['confirmed' => true])->assertOk();

    expect(Media::query()->find($image->id))->toBeNull()
        ->and(is_file($this->root.'/'.$image->path))->toBeFalse()
        ->and(DB::table('media_usages')->where('media_id', $image->id)->exists())->toBeFalse();

    // The editor shows the current file of the text, and nothing for a deleted one.
    $field = app(SchemaRepository::class)->get()->type('referencia')->fields[2];
    $html = "<img src=\"/old.png\" data-media-id=\"{$pdf->id}\"><img src=\"/x.png\" data-media-id=\"{$image->id}\">";
    expect(app(RichtextField::class)->toForm($html, $field))->toBe('<img src="/media/'.$pdf->path.'" data-media-id="'.$pdf->id.'">');
});

test('a text with nothing but an image is kept', function (): void {
    $image = ($this->media)(($this->upload)('kep.png', testPng(20, 20)));
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('referencia'), 'Projekt', $this->developer);
    $html = "<img src=\"/media/{$image->path}\" alt=\"\" data-media-id=\"{$image->id}\">";

    $this->put("/admin/content/referencia/{$entry->id}", [
        'title' => 'Projekt', 'slug' => 'projekt', 'parent_id' => null, 'status' => 'draft', 'published_at' => null, 'terms' => [],
        'fields' => ['leiras' => $html],
    ])->assertSessionHasNoErrors();

    expect($entry->refresh()->fields['leiras'])->toContain("data-media-id=\"{$image->id}\"")
        ->and(DB::table('media_usages')->where('field_key', 'leiras')->count())->toBe(1);
});

test('the editor gets what its media fields show', function (): void {
    $image = ($this->media)(($this->upload)('kep.png', testPng(20, 20)));
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('referencia'), 'Projekt', $this->developer);
    $entry->fields = [...$entry->fields, 'galeria' => [$image->id]];
    $entry->save();

    expect($this->get("/admin/content/referencia/{$entry->id}")->inertiaProps("media.{$image->id}"))
        ->toMatchArray(['id' => $image->id, 'name' => 'kep.png', 'kind' => 'image']);
});

test('deleting several at once spares those in use unless confirmed', function (): void {
    $free = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\na"));
    $used = ($this->media)(($this->upload)('b.pdf', "%PDF-1.4\nb"));
    $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('referencia'), 'Projekt', $this->developer);
    DB::table('media_usages')->insert(['media_id' => $used->id, 'entry_id' => $entry->id, 'field_key' => 'x']);

    $this->postJson('/admin/media/delete', ['ids' => [$free->id, $used->id]])->assertJson(['deleted' => [$free->id], 'in_use' => ['b.pdf']]);
    $this->postJson('/admin/media/delete', ['ids' => [$used->id], 'confirmed' => true])->assertJson(['deleted' => [$used->id]]);
});

// --- Folders --------------------------------------------------------------------------

test('folders nest, cannot go inside themselves, and leave their content to the parent', function (): void {
    $this->postJson('/admin/media/folders', ['name' => 'Projektek'])->assertOk();
    $parent = MediaFolder::query()->firstOrFail();
    $this->postJson('/admin/media/folders', ['name' => '2027', 'parent_id' => $parent->id])->assertOk()->assertJsonPath('folders.1', fn (array $row) => $row['depth'] === 1);
    $child = MediaFolder::query()->where('name', '2027')->firstOrFail();

    $this->putJson("/admin/media/folders/{$parent->id}", ['name' => 'Projektek', 'parent_id' => $child->id])->assertStatus(422);

    $media = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\nx", ['folder_id' => $child->id]));
    expect($media->folder_id)->toBe($child->id)
        ->and($this->get("/admin/media?folder={$child->id}")->inertiaProps('page.total'))->toBe(1)
        ->and($this->get('/admin/media?folder=root')->inertiaProps('page.total'))->toBe(0);

    $this->deleteJson("/admin/media/folders/{$child->id}")->assertOk();
    expect($media->refresh()->folder_id)->toBe($parent->id);

    $this->postJson('/admin/media/move', ['ids' => [$media->id], 'folder_id' => null])->assertJson(['moved' => 1]);
    expect($media->refresh()->folder_id)->toBeNull();
});

// --- Rights ---------------------------------------------------------------------------

test('a role without the media rights gets 403 everywhere', function (): void {
    $media = ($this->media)(($this->upload)('a.pdf', "%PDF-1.4\nx"));
    $folder = MediaFolder::query()->forceCreate(['name' => 'Mappa']);
    Role::query()->forceCreate(['key' => 'olvaso', 'name' => 'Olvasó', 'capabilities' => ['media.view'], 'requires_two_factor' => false]);
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);

    $this->actingAs(User::factory()->role('semmi')->create());
    $this->get('/admin/media')->assertForbidden();
    $this->getJson('/admin/media/browse')->assertForbidden();
    $this->getJson("/admin/media/{$media->id}")->assertForbidden();

    $this->actingAs(User::factory()->role('olvaso')->create());
    $this->get('/admin/media')->assertOk();
    $this->postJson('/admin/media/uploads', ['name' => 'a.pdf', 'size' => 1])->assertForbidden();
    $this->putJson("/admin/media/{$media->id}", ['alt' => 'x'])->assertForbidden();
    $this->postJson('/admin/media/move', ['ids' => [$media->id]])->assertForbidden();
    $this->postJson('/admin/media/folders', ['name' => 'x'])->assertForbidden();
    $this->deleteJson("/admin/media/folders/{$folder->id}")->assertForbidden();
    $this->deleteJson("/admin/media/{$media->id}")->assertForbidden();
    $this->postJson('/admin/media/delete', ['ids' => [$media->id]])->assertForbidden();

    // Editors manage the library, but not its settings.
    $this->actingAs($this->editor);
    $this->get('/admin/media')->assertOk();
    $this->get('/admin/site/media')->assertForbidden();
    $this->put('/admin/site/media', ['allowed_types' => ['zip'], 'max_upload_mb' => 5])->assertForbidden();
});

test('the settings choose from the known types only', function (): void {
    $this->get('/admin/site/media')->assertOk()->assertInertia(fn ($page) => $page->where('values.max_upload_mb', 64)->has('server.formats'));

    $this->put('/admin/site/media', ['allowed_types' => ['pdf', 'exe'], 'max_upload_mb' => 10])->assertSessionHasErrors('allowed_types.1');
    $this->put('/admin/site/media', ['allowed_types' => ['pdf'], 'max_upload_mb' => 10])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('media.allowed_types'))->toBe(['pdf']);
});
