<?php

declare(strict_types=1);

use App\Media\Models\Media;
use App\Media\Models\MediaKind;
use App\Media\Models\MediaStatus;
use App\Rendering\Pages\PageMedia;
use App\Rendering\Pages\RenderedPage;

beforeEach(function (): void {
    $size = fn (int $width, string $name): array => ['width' => $width, 'height' => (int) ($width / 2), 'files' => ['jpg' => "2026/12/{$name}.jpg"]];
    Media::query()->forceCreate([
        'path' => '2026/12/kep.jpg', 'filename' => 'kep.jpg', 'original_name' => 'kep.jpg', 'extension' => 'jpg',
        'mime' => 'image/jpeg', 'kind' => MediaKind::Image, 'size' => 10, 'width' => 2400, 'height' => 1200,
        'checksum' => str_repeat('b', 64), 'status' => MediaStatus::Ready, 'alt' => [],
        'variants' => ['sizes' => ['medium' => $size(600, 'kep-600'), 'large' => $size(1024, 'kep-1024'), 'xlarge' => $size(1920, 'kep-1920')]],
    ]);
    $this->apply = fn (string $main, string $design = '', string $css = ''): RenderedPage => app(PageMedia::class)
        ->apply(new RenderedPage(header: '', main: $main, footer: '', defaultsCss: '', designCss: $design, pageCss: $css, schema: []));
});

test('the first large image is asked for at once, the others when they come near', function (): void {
    $image = '<img src="/media/2026/12/kep.jpg" alt="" loading="lazy">';
    [$first, $second] = explode('<p>', ($this->apply)($image.'<p>'.$image)->main);

    expect($first)->toContain('fetchpriority="high"')->toContain('width="2400" height="1200"')->toContain('/media/2026/12/kep-600.jpg 600w')->not->toContain('loading="lazy"')
        ->and($second)->toContain('loading="lazy"')->toContain('sizes="auto, 100vw"')->not->toContain('fetchpriority');
});

test('an image far down, or one that is not in the library, is left lazy', function (): void {
    $main = ($this->apply)('<p>'.str_repeat('szöveg ', 300).'</p><img src="/media/2026/12/kep.jpg" alt="" loading="lazy">')->main;
    $other = '<img src="https://example.com/x.jpg" alt="" loading="lazy">';

    expect($main)->toContain('loading="lazy"')->not->toContain('fetchpriority')->and(($this->apply)($other)->main)->toBe($other);
});

test('an image that takes its width from its file does not measure itself', function (): void {
    $main = ($this->apply)('<p>'.str_repeat('szöveg ', 300).'</p><img class="logo" src="/media/2026/12/kep.jpg" alt="" loading="lazy">', '.logo{width:auto}')->main;

    expect($main)->toContain('sizes="100vw"');
});

test('a background comes in the size of the window, and the head knows of the first one', function (): void {
    $page = ($this->apply)('<section class="b-section e-hero01"><h1>Üdv</h1></section>', '', ".e-hero01{background-image:url(\"/media/2026/12/kep.jpg\")}\n");

    expect($page->pageCss)->toContain('url("/media/2026/12/kep.jpg")')->toContain('@media (max-width:1600px)')->toContain('url("/media/2026/12/kep-1920.jpg")')
        ->toContain('@media (max-width:767px)')->toContain('url("/media/2026/12/kep-1024.jpg")')->toMatch('/\.e-hero01\{background-image:var\(--bg-[0-9a-f]{8}\)\}/')
        ->and(array_column($page->preloads, 'href'))->toBe(['/media/2026/12/kep-1024.jpg', '/media/2026/12/kep-1920.jpg', '/media/2026/12/kep.jpg'])
        ->and($page->preloads[0]['media'])->toBe('(max-width:767px)');
});

test('the fonts of the text and of the main heading are known from the head', function (): void {
    $face = fn (string $family, string $file, string $weight, string $more = ''): string => "@font-face{font-family:\"{$family}\";src:url(\"{$file}\") format(\"woff2\");font-weight:{$weight};font-style:normal;font-display:swap{$more}}";
    $rules = ":root{--font-text:\"Inter\";--font-sans:\"Straqe Sans\"}\nbody{font-family:var(--font-text)}\nh1{font-family:var(--font-sans);font-weight:700}";
    $files = fn (string $design): array => array_column(($this->apply)('<p>x</p>', $design)->preloads, 'href');

    // Uploaded files: the one whose weight is nearest.
    expect($files($face('Inter', '/media/inter-400.woff2', '400')."\n".$face('Inter', '/media/inter-700.woff2', '700')."\n".$face('Straqe Sans', '/media/sans-800.woff2', '800')."\n".$rules))
        ->toBe(['/media/inter-400.woff2', '/media/sans-800.woff2']);

    // A font cut by script: only its Latin part, whatever the weight is.
    $system = $face('Straqe Sans', '/assets/fonts/sans-cyrillic.woff2', '100 900', ';unicode-range:U+0301,U+0400-052F')."\n".$face('Straqe Sans', '/assets/fonts/sans-latin.woff2', '100 900', ';unicode-range:U+0000-00FF,U+0131');

    expect($files($face('Inter', '/media/inter-400.woff2', '400')."\n".$system."\n".$rules))->toBe(['/media/inter-400.woff2', '/assets/fonts/sans-latin.woff2'])
        ->and($files($rules))->toBe([]);
});
