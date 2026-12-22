<?php

declare(strict_types=1);

use App\Core\Models\User;
use App\Core\Notifications\TestMail;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Mail\SubmissionNotification;
use App\Forms\Models\Submission;

test('every mail gets the logo, the button colour and the footer of the site', function (): void {
    app(Settings::class)->set(['mail.logo' => '/media/logo.png', 'mail.brand_color' => '#116dff', 'mail.footer' => "Pixel Kft.\n1234 Budapest"]);

    $html = (string) (new TestMail)->toMail()->action('Megnyitás', 'https://pelda.hu')->render();

    expect($html)->toContain('src="'.rtrim(config()->string('app.url'), '/').'/media/logo.png"')
        ->toContain('background-color: #116dff')
        ->toContain('color: #ffffff')
        ->toContain('Pixel Kft.<br>')
        ->not->toContain('laravel.com');
});

test('without settings the site name heads the mail and a light colour gets dark text', function (): void {
    app(Settings::class)->set(['site.name' => 'Pékség', 'mail.brand_color' => '#ffe066']);

    $html = (string) (new TestMail)->toMail()->action('Megnyitás', 'https://pelda.hu')->render();

    expect($html)->toContain('Pékség')->toContain('color: #1a1a1a')->toContain('© '.date('Y').' Pékség');
});

test('a form mail comes in the same frame, the visitor\'s text escaped', function (): void {
    $developer = User::factory()->developer()->create();
    $form = app(FormService::class)->create('Kapcsolat', $developer);
    $submission = Submission::query()->create(['form_id' => $form->id, 'page' => '/', 'data' => [
        ['key' => 'uzenet', 'label' => 'Üzenet', 'type' => 'textarea', 'value' => '<script>alert(1)</script> **vastag**'],
    ]]);
    app(Settings::class)->set(['mail.brand_color' => '#116dff']);

    $html = (new SubmissionNotification($submission->id))->render();

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; **vastag**')
        ->not->toContain('<script>alert')
        ->not->toContain('<strong>vastag</strong>')
        ->toContain('background-color: #116dff');
});

test('the look is saved by those who manage the mail settings, checked', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put('/admin/site/mail/look', ['brand_color' => 'red', 'logo' => 'javascript:alert(1)'])
        ->assertSessionHasErrors(['brand_color', 'logo']);
    $this->actingAs($admin)->put('/admin/site/mail/look', ['brand_color' => '#116DFF', 'logo' => 'https://cdn.pelda.hu/logo.png', 'footer' => 'Pixel Kft.'])
        ->assertSessionHasNoErrors();

    expect(app(Settings::class)->string('mail.brand_color'))->toBe('#116dff');
    $this->actingAs($admin)->get('/admin/site/mail/preview')->assertOk()->assertSee('https://cdn.pelda.hu/logo.png', false);

    $editor = User::factory()->create();
    $this->actingAs($editor)->put('/admin/site/mail/look', ['brand_color' => '#000000'])->assertForbidden();
    $this->actingAs($editor)->get('/admin/site/mail/preview')->assertForbidden();
});
