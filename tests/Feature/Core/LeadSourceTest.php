<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Leads\LeadSources;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Models\Submission;
use App\Forms\SubmissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('a visit is sorted into its channel', function (array $visit, array $expected): void {
    expect(array_intersect_key(LeadSources::classify($visit), $expected))->toBe($expected);
})->with([
    'a Google Ads click' => [['gclid' => 'Cj0KCQ-abc_1', 'landing' => '/ajanlat'], ['channel' => 'paid', 'source' => 'google', 'medium' => 'cpc', 'gclid' => 'Cj0KCQ-abc_1', 'landing_page' => '/ajanlat']],
    'a Meta ad with its parameters' => [['utm_source' => 'Facebook', 'utm_medium' => 'paid_social', 'utm_campaign' => 'Tavasz 2027'], ['channel' => 'paid', 'source' => 'facebook', 'medium' => 'paid_social', 'campaign' => 'Tavasz 2027']],
    'a newsletter' => [['utm_source' => 'mailchimp', 'utm_medium' => 'email'], ['channel' => 'email', 'source' => 'mailchimp']],
    'a campaign without a medium' => [['utm_source' => 'partner'], ['channel' => 'campaign', 'source' => 'partner']],
    'a Facebook post' => [['click' => 'fbclid', 'referrer' => 'l.facebook.com'], ['channel' => 'social', 'source' => 'facebook']],
    'a Bing ad without parameters' => [['click' => 'msclkid'], ['channel' => 'paid', 'source' => 'bing', 'medium' => 'cpc']],
    'a Google search' => [['referrer' => 'www.google.com'], ['channel' => 'organic', 'source' => 'google']],
    'a British Google search' => [['referrer' => 'www.google.co.uk'], ['channel' => 'organic', 'source' => 'google']],
    'ChatGPT' => [['referrer' => 'chatgpt.com'], ['channel' => 'ai', 'source' => 'chatgpt']],
    'Gemini, not Google search' => [['referrer' => 'gemini.google.com'], ['channel' => 'ai', 'source' => 'gemini']],
    'a tweet' => [['referrer' => 't.co'], ['channel' => 'social', 'source' => 'twitter']],
    'another site' => [['referrer' => 'blog.pelda.hu'], ['channel' => 'referral', 'source' => 'blog.pelda.hu']],
    'typed in' => [[], ['channel' => 'direct', 'source' => null]],
    'what is not kept' => [['gclid' => 'abc"><script>', 'landing' => '//evil.example/x', 'utm_source' => "  x\u{0}y  "], ['channel' => 'campaign', 'source' => 'xy', 'gclid' => null, 'landing_page' => null]],
]);

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Storage::fake('local');
    Mail::fake();
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Ajánlat', $this->developer);
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Ajánlat', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(),
        'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]]])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (array $lead) => $this->postJson($this->path, [
        '_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Kérek ajánlatot.'],
        'cms_lead' => json_encode($lead),
    ]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('only when it is switched on, and then only with marketing consent', function (): void {
    $html = (string) $this->get($this->path)->getContent();
    expect($html)->toContain('data-cms-lead')->not->toContain('sessionStorage.setItem(K');
    ($this->send)(['utm_source' => 'google', 'gclid' => 'abc']);
    expect(DB::table('lead_sources')->count())->toBe(0);

    app(Settings::class)->set([LeadSources::SETTING => true]);
    File::deleteDirectory(config()->string('cms.page_cache'));
    $html = (string) $this->get($this->path)->getContent();
    // The banner shows, and the script waits for the marketing consent.
    expect($html)->toContain('<script type="text/plain" data-cms-consent="marketing">(function(){var K=\'cms_lead\'')->toContain('data-cms-consent-action="accept"');
});

test('a form sent keeps where the visitor came from, until it is deleted', function (): void {
    app(Settings::class)->set([LeadSources::SETTING => true]);
    ($this->send)(['utm_source' => 'facebook', 'utm_medium' => 'paid_social', 'utm_campaign' => 'Tél', 'landing' => '/ajanlat'])->assertOk();
    $submission = Submission::query()->sole();

    $this->actingAs($this->developer)->get("/admin/forms/submissions/{$submission->id}")->assertInertia(fn ($page) => $page
        ->where('submission.lead.channel', 'paid')->where('submission.lead.campaign', 'Tél')->where('submission.lead.landing_page', '/ajanlat'));

    app(SubmissionService::class)->delete($this->form, [$submission->id], $this->developer);
    expect(DB::table('lead_sources')->count())->toBe(0);
});

test('the report counts by channel and source, and Google Ads gets its clicks', function (): void {
    app(Settings::class)->set([LeadSources::SETTING => true]);
    ($this->send)(['gclid' => 'Cj0-first', 'utm_campaign' => 'Márka']);
    ($this->send)(['referrer' => 'chatgpt.com']);
    ($this->send)(['referrer' => 'www.google.hu']);
    DB::table('lead_sources')->insert(['subject_type' => 'order', 'subject_id' => '01jfxorderaaaaaaaaaaaaaaaa', 'channel' => 'paid', 'source' => 'google', 'medium' => 'cpc', 'gclid' => 'Cj0-order', 'value' => 129_900_000, 'currency' => 'HUF', 'created_at' => now()->subDays(2)]);
    DB::table('lead_sources')->insert(['subject_type' => 'order', 'subject_id' => '01jfxorderbbbbbbbbbbbbbbbb', 'channel' => 'direct', 'value' => 10_000_000, 'currency' => 'HUF', 'created_at' => now()->subDays(60)]);

    $this->actingAs($this->developer)->get('/admin/site/leads')->assertOk()->assertInertia(fn ($page) => $page
        ->component('site/Leads')->where('days', 30)
        ->where('report.total', 4)->where('report.forms', 3)->where('report.orders', 1)->where('report.value', 129_900_000)->where('report.currency', 'HUF')
        ->where('report.channels.0', ['channel' => 'paid', 'forms' => 1, 'orders' => 1, 'value' => 129_900_000]));
    $this->get('/admin/site/leads?days=90')->assertInertia(fn ($page) => $page->where('report.total', 5));

    // Without the name of the conversion there is nothing to import.
    $this->get('/admin/site/leads/google-ads')->assertStatus(422);
    $this->put('/admin/site/leads', ['enabled' => true, 'conversion' => 'Ajánlatkérés'])->assertSessionHasNoErrors();
    $csv = $this->get('/admin/site/leads/google-ads')->assertOk()->streamedContent();
    expect($csv)->toStartWith("Parameters:TimeZone=Europe/Budapest\nGoogle Click ID,Conversion Name,Conversion Time,Conversion Value,Conversion Currency\n")
        ->toContain('Cj0-first,Ajánlatkérés,')->toContain(',12990.00,HUF');

    $role = Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['content.view']]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    $this->get('/admin/site/leads')->assertForbidden();
    $this->get('/admin/site/leads/google-ads')->assertForbidden();
});
