<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Schema\SchemaRepository;
use App\Core\Mail\MailBrand;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;

test('a user pins an entry from the editor and finds it on the dashboard; pins are their own', function (): void {
    $admin = User::factory()->admin()->create();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Árlista', $admin);

    $this->actingAs($admin)->post("/admin/content/page/{$page->id}/pin")->assertRedirect();
    expect($this->actingAs($admin)->get("/admin/content/page/{$page->id}")->inertiaProps('pinned'))->toBeTrue();
    $this->actingAs($admin)->getJson('/admin/content-pins')->assertOk()
        ->assertJsonPath('data.0.title', 'Árlista')
        ->assertJsonPath('data.0.url', "/admin/content/page/{$page->id}");

    // Someone else's dashboard stays empty.
    $this->actingAs(User::factory()->admin()->create())->getJson('/admin/content-pins')->assertJsonCount(0, 'data');

    // A second press takes it off.
    $this->actingAs($admin)->post("/admin/content/page/{$page->id}/pin");
    $this->actingAs($admin)->getJson('/admin/content-pins')->assertJsonCount(0, 'data');

    // Only what the user may edit.
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $this->actingAs(User::factory()->role('semmi')->create())->post("/admin/content/page/{$page->id}/pin")->assertForbidden();
});

test('the sign-in page gets the logo and colour of the e-mails, signed-in pages do not', function (): void {
    app(Settings::class)->set(['mail.logo' => 'https://pelda.hu/logo.png', 'mail.brand_color' => '#116dff', 'site.name' => 'Példa Kft.']);

    $this->get('/admin/login')->assertOk()->assertInertia(fn ($page) => $page
        ->where('brand.logo', 'https://pelda.hu/logo.png')
        ->where('brand.color', '#116dff')
        ->where('brand.name', 'Példa Kft.'));

    $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn ($page) => $page->where('brand', null));

    // Without a colour of its own the sign-in page keeps the admin's.
    app(Settings::class)->set(['mail.brand_color' => MailBrand::DEFAULT_COLOR]);
    auth()->logout();
    $this->get('/admin/login')->assertInertia(fn ($page) => $page->where('brand.color', null));
});
