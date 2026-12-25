<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Rendering\Consent\CustomCode;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    $this->developer = User::factory()->developer()->create();
    $this->make = function (string $title, array $changes = []): Entry {
        $entry = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), $title, $this->developer);
        $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'blocks' => [['id' => 'head01', 'type' => 'heading', 'settings' => ['text' => $title], 'style' => []]], ...$changes])->save();

        return $entry->fresh();
    };
    $this->page = ($this->make)('Rólunk');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('without measuring codes there is no banner and no Google code', function (): void {
    $this->get($this->page->path)->assertOk()->assertDontSee('cms-consent', false)->assertDontSee('gtag(', false);
});

test('in basic mode the codes wait for consent, Google gets "denied" first', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567', 'tracking.meta_pixel' => '123456789012']);

    $html = $this->get($this->page->path)->assertOk()->getContent();

    expect($html)->toContain("gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',personalization_storage:'denied'")
        // Consent Mode v2: every signal is updated, and Tag Manager gets an event to start tags on.
        ->toContain("personalization_storage:c.m?'granted':'denied'")
        ->toContain("dataLayer.push({event:'cms_consent_update'")
        ->toContain('<script type="text/plain" data-cms-consent="statistics" data-src="https://www.googletagmanager.com/gtag/js?id=G-ABC1234567"></script>')
        ->toContain('<script type="text/plain" data-cms-consent="marketing">!function(f,b,e,v,n,t,s)')
        ->not->toContain('<script async src="https://www.googletagmanager.com/gtag/js')
        ->toContain('<div class="cms-consent" id="cms-consent"')
        ->toContain('<input type="checkbox" name="statistics">')->toContain('<input type="checkbox" name="marketing">')
        ->toContain('data-cms-consent-action="reject">Elutasítom</button>');
});

test('in advanced mode the Google tag loads at once, still "denied"', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567', 'consent.mode' => 'advanced']);

    expect($this->get($this->page->path)->getContent())
        ->toContain('<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC1234567"></script>')
        ->toContain("gtag('set','ads_data_redaction',true)")
        ->toContain("analytics_storage:'denied'")
        ->not->toContain('<input type="checkbox" name="marketing">');
});

test('the scripts of the own code wait for consent too', function (): void {
    $gated = CustomCode::gated(['code' => '<script src="https://x.example/a.js" async></script><script type="text/javascript">hj(1)</script>', 'category' => 'statistics']);

    expect($gated)->toBe('<script type="text/plain" data-cms-consent="statistics" data-src="https://x.example/a.js" async></script><script type="text/plain" data-cms-consent="statistics">hj(1)</script>');
});

test('the banner speaks the page\'s language, links the privacy notice and can be reworded', function (): void {
    app(Settings::class)->set(['languages.others' => ['en'], 'tracking.gtm' => 'GTM-ABC1234']);
    $privacy = ($this->make)('Adatkezelés');
    app(Settings::class)->set(['consent.privacy_page' => $privacy->id, 'consent.texts' => ['hu' => ['title' => 'Sütiket használunk', 'text' => '']]]);
    $english = app(EntryService::class)->translate($this->page, 'en', $this->developer);
    $english->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'slug' => 'about', 'path' => '/about'])->save();

    $this->get($this->page->path)->assertSee('Sütiket használunk')->assertSee('href="'.$privacy->path.'">Adatkezelési tájékoztató</a>', false);
    $this->get('/en/about')->assertSee('This website uses cookies.')->assertSee('>Accept</button>', false);
});

test('a preview of the admin runs no measuring code', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567']);

    $this->actingAs($this->developer)->get("/admin/preview/page/{$this->page->id}")->assertOk()->assertDontSee('cms-consent', false);
});

test('saving changed codes asks every visitor again; wrong ids are refused', function (): void {
    $admin = User::factory()->admin()->create();
    $valid = ['ga4' => 'g-abc1234567', 'gtm' => '', 'meta_pixel' => '', 'mode' => 'basic', 'custom_category' => 'marketing', 'gtm_category' => 'marketing', 'texts' => []];

    $this->actingAs($admin)->put('/admin/site/consent', $valid)->assertSessionHasNoErrors();
    expect(app(Settings::class)->string('tracking.ga4'))->toBe('G-ABC1234567')->and(app(Settings::class)->integer('consent.version'))->toBe(2);

    $this->actingAs($admin)->put('/admin/site/consent', $valid);
    expect(app(Settings::class)->integer('consent.version'))->toBe(2);

    $this->actingAs($admin)->put('/admin/site/consent', [...$valid, 'ga4' => 'UA-1234', 'meta_pixel' => 'abc'])->assertSessionHasErrors(['ga4', 'meta_pixel']);
});

test('the own code is a developer\'s; the page is for those with the right', function (): void {
    $admin = User::factory()->admin()->create();
    $valid = ['ga4' => '', 'gtm' => '', 'meta_pixel' => '', 'mode' => 'basic', 'custom_category' => 'marketing', 'gtm_category' => 'marketing', 'texts' => [], 'custom_code' => '<script>x()</script>'];

    $this->actingAs($admin)->put('/admin/site/consent', $valid);
    expect(app(Settings::class)->string('tracking.custom_code'))->toBe('');

    $this->actingAs($this->developer)->put('/admin/site/consent', $valid);
    expect(app(Settings::class)->string('tracking.custom_code'))->toBe('<script>x()</script>');

    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $nobody = User::factory()->role('semmi')->create();
    $this->actingAs($nobody)->get('/admin/site/consent')->assertForbidden();
    $this->actingAs($nobody)->put('/admin/site/consent', $valid)->assertForbidden();
});

test('the cookies of a withdrawn consent are deleted, before the page is loaded again', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567', 'tracking.meta_pixel' => '123456789012']);
    $html = (string) $this->get($this->page->path)->assertOk()->getContent();

    expect($html)->toContain("r.push('_ga','_gid'")->toContain("r.push('_gcl_','_fbp','_fbc')")->toContain('clean(c.s,c.m);location.reload()');
});

test('Tag Manager waits for consent in both modes', function (): void {
    foreach (['basic', 'advanced'] as $mode) {
        app(Settings::class)->set(['tracking.gtm' => 'GTM-ABC1234', 'consent.mode' => $mode]);
        File::deleteDirectory(config()->string('cms.page_cache'));

        expect($this->get($this->page->path)->getContent())
            // A container may hold advertising tags: it waits for the marketing consent unless the site says otherwise.
            ->toContain('<script type="text/plain" data-cms-consent="marketing">(function(w,d,s,l,i)')
            ->not->toContain('<script>(function(w,d,s,l,i)');
    }

    app(Settings::class)->set(['tracking.gtm_category' => 'any']);
    File::deleteDirectory(config()->string('cms.page_cache'));
    expect($this->get($this->page->path)->getContent())
        ->toContain('<script type="text/plain" data-cms-consent="any">(function(w,d,s,l,i)')
        ->toContain('<input type="checkbox" name="statistics">');
});

test('the choice carries its time, and it can always be opened again', function (): void {
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567']);

    expect($this->get($this->page->path)->getContent())
        ->toContain('t:Math.floor(Date.now()/1000)')
        ->toContain("o.setAttribute('data-cms-consent-open','')");
});

test('purchases and sent forms are told to the codes agreed to, and the unseen page counts no visit (D-146)', function (): void {
    // Nothing to tell anybody.
    $this->get('/cms-meres')->assertNotFound();
    app(Settings::class)->set(['tracking.ga4' => 'G-ABC1234567', 'tracking.meta_pixel' => '123456789012']);

    expect($this->get($this->page->path)->getContent())
        ->toContain('window.cmsEvents=')
        ->toContain('<script type="text/plain" data-cms-consent="statistics">cmsEvents.listen(\'ga4\'')
        ->toContain('<script type="text/plain" data-cms-consent="marketing">cmsEvents.listen(\'pixel\'')
        ->not->toContain('<script>cmsEvents.listen');

    $frame = $this->get('/cms-meres')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    expect($frame->getContent())->toContain('send_page_view:false')->not->toContain("'PageView'")->not->toContain('id="cms-consent"')->toContain("cmsEvents.listen('ga4'");

    app(Settings::class)->set(['tracking.events' => false]);
    $this->get('/cms-meres')->assertNotFound();
    expect($this->get($this->page->path)->getContent())->toContain('G-ABC1234567')->not->toContain('cmsEvents.listen');
});
