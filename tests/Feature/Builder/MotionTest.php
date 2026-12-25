<?php

declare(strict_types=1);

use App\Builder\Design\DesignSystem;
use App\Builder\Rendering\Animation;
use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use Illuminate\Support\Facades\File;

/*
 * The movements of the elements and of the whole site (D-145). What each
 * draws is in the shared samples (87, and 08 of the design).
 */
beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $developer = User::factory()->developer()->create();
    $this->html = function (?array $animation) use ($developer): string {
        $service = app(EntryService::class);
        $page = $service->create(app(SchemaRepository::class)->get()->type('page'), 'Mozgás', $developer);
        $service->saveBlocks($page, [['id' => 'txt001', 'type' => 'text', 'settings' => ['text' => 'Szöveg'], 'style' => [], ...($animation === null ? [] : ['animation' => $animation])]], $developer);
        $service->setStatus($page->fresh(), EntryStatus::Published, $developer);

        return (string) $this->get('/'.$page->fresh()->path)->assertOk()->getContent();
    };
});

test('an animation keeps only what its type can do, and not what it does unasked', function (): void {
    $base = ['duration' => '600', 'delay' => '0', 'repeat' => false, 'stagger' => '0', 'strength' => '2'];

    expect(Animation::clean(['type' => 'clip', 'shape' => 'circle', 'ease' => 'soft', 'hold' => 'long', 'small' => true]))->toEqual(['type' => 'clip', ...$base, 'ease' => 'soft', 'shape' => 'circle'])
        ->and(Animation::clean(['type' => 'expand', 'mode' => 'grow', 'hold' => 'forever', 'small' => true, 'ease' => 'soft']))->toEqual(['type' => 'expand', ...$base, 'small' => true])
        ->and(Animation::clean(['type' => 'lit', 'by' => 'lines', 'small' => true]))->toEqual(['type' => 'lit', ...$base, 'by' => 'lines']);
});

test('a page gets only the scripts its movements need', function (?array $animation, array $scripts): void {
    $html = ($this->html)($animation);

    foreach (['split' => 'window.cmsSplit = function', 'animations' => 'new IntersectionObserver', 'motion' => 'kinds.expand'] as $name => $sign) {
        in_array($name, $scripts, true) ? expect($html)->toContain($sign) : expect($html)->not->toContain($sign);
    }

    // Hidden before it comes in only where a script shows it again.
    expect(str_contains($html, "classList.add('cms-anim')"))->toBe(in_array('animations', $scripts, true));
})->with([
    'none' => [null, []],
    'coming in' => [['type' => 'blur'], ['animations']],
    'word by word' => [['type' => 'words'], ['split', 'animations']],
    'lighting up' => [['type' => 'lit'], ['split', 'motion']],
    'opening' => [['type' => 'expand'], ['motion']],
    'by the browser alone' => [['type' => 'scroll-zoom'], []],
]);

test('the movements of the whole site are kept by name and reach every page', function (): void {
    app(DesignSystem::class)->save(['motion' => ['ease' => 'soft', 'speed' => 'warp', 'transition' => 'fade', 'fog' => '}body{display:none']]);

    expect(app(DesignSystem::class)->get()['motion'])->toBe(['ease' => 'soft', 'transition' => 'fade'])
        ->and(app(DesignSystem::class)->css())->toContain('--cms-ease:cubic-bezier(.16,1,.3,1)')->toContain('@view-transition{navigation:auto}')->not->toContain('display:none');
});
