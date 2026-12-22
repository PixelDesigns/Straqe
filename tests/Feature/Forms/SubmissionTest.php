<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Mail\MailText;
use App\Forms\Mail\SubmissionConfirmation;
use App\Forms\Mail\SubmissionNotification;
use App\Forms\Models\Submission;
use App\Forms\Models\SubmissionFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Storage::fake('local');
    Mail::fake();
    $this->developer = User::factory()->developer()->create();
    $this->form = app(FormService::class)->create('Állás', $this->developer);
    app(FormService::class)->update($this->form, 'Állás', [
        ...$this->form->fields,
        ['key' => 'oneletrajz', 'type' => 'file', 'label' => 'Önéletrajz', 'accept' => ['pdf'], 'max_mb' => 2],
    ], [
        'notify' => ['enabled' => true, 'to' => 'hr@pelda.hu, rossz-cim', 'subject' => 'Jelentkezés: {nev}', 'body' => '{minden_mezo}'],
        'confirm' => ['enabled' => true, 'field' => 'email', 'subject' => 'Köszönjük, {nev}!', 'body' => 'Megkaptuk.'],
    ], $this->developer);
    $this->form = $this->form->fresh();
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Karrier', $this->developer);
    $page->forceFill([
        'status' => EntryStatus::Published,
        'published_at' => now()->subHour(),
        'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]],
    ])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (array $changes = [], array $files = []) => $this->postJson($this->path, array_replace_recursive([
        '_embed' => 'form:'.$this->form->id,
        '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Jelentkeznék.'],
    ], $changes) + ['f' => []] + [], $files === [] ? [] : ['CONTENT_TYPE' => 'multipart/form-data']);
    RateLimiter::clear('form:'.$this->form->id.'|127.0.0.1');
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

function pdf(string $name = 'cv.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
}

test('a file is kept outside the public folder and named by chance', function (): void {
    $this->post($this->path, [
        '_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'Jelentkeznék.', 'oneletrajz' => pdf()],
    ], ['Accept' => 'application/json'])->assertOk()->assertJson(['ok' => true]);

    $file = SubmissionFile::query()->sole();
    expect($file->name)->toBe('cv.pdf')
        ->and($file->mime)->toBe('application/pdf')
        ->and($file->path)->toStartWith('form-uploads/')->not->toContain('cv.pdf')
        ->and(Storage::disk('local')->exists($file->path))->toBeTrue()
        ->and(collect(Submission::query()->sole()->data)->firstWhere('key', 'oneletrajz')['value'])->toBe('cv.pdf');
});

test('a renamed script or a wrong type is refused', function (UploadedFile $file): void {
    $this->post($this->path, [
        '_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'x', 'oneletrajz' => $file],
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonStructure(['errors' => ['oneletrajz']]);

    expect(Submission::query()->count())->toBe(0)->and(SubmissionFile::query()->count())->toBe(0);
})->with([
    'php named pdf' => fn () => UploadedFile::fake()->createWithContent('cv.pdf', '<?php echo "hi"; ?>'),
    'pdf with a script inside' => fn () => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n<?php system('id'); ?>\n%%EOF"),
    'not allowed type' => fn () => UploadedFile::fake()->createWithContent('cv.docx', 'PK'),
    'too big' => fn () => UploadedFile::fake()->create('cv.pdf', 3 * 1024, 'application/pdf'),
]);

test('a sent file is given only to someone signed in with the right', function (): void {
    $this->post($this->path, [
        '_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'x', 'oneletrajz' => pdf()],
    ], ['Accept' => 'application/json'])->assertOk();
    $file = SubmissionFile::query()->sole();

    $this->get("/admin/forms/files/{$file->id}")->assertRedirect();
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $this->actingAs(User::factory()->role('semmi')->create())->get("/admin/forms/files/{$file->id}")->assertForbidden();
    $this->actingAs(User::factory()->create())->get("/admin/forms/files/{$file->id}")
        ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertDownload('cv.pdf');
});

test('the e-mails go to the queue, with the answers filled in', function (): void {
    ($this->send)()->assertOk();

    Mail::assertQueued(SubmissionNotification::class, fn (SubmissionNotification $mail): bool => $mail->hasTo('hr@pelda.hu') && ! $mail->hasTo('rossz-cim'));
    Mail::assertQueued(SubmissionConfirmation::class, fn (SubmissionConfirmation $mail): bool => $mail->hasTo('anna@pelda.hu'));

    $notification = new SubmissionNotification(Submission::query()->sole()->id);
    expect($notification->envelope()->subject)->toBe('Jelentkezés: Kiss Anna')
        ->and($notification->envelope()->replyTo[0]->address)->toBe('anna@pelda.hu');
    $notification->assertSeeInText('Név: Kiss Anna');
    $notification->assertSeeInHtml('E-mail-cím: anna@pelda.hu');
});

test('without recipients the notification goes to the sender address of the site; a robot gets no mail', function (): void {
    app(FormService::class)->update($this->form, 'Állás', $this->form->fields, ['notify' => ['enabled' => true, 'to' => []]], $this->developer);
    app(Settings::class)->set(['mail.from_address' => 'info@pelda.hu']);

    ($this->send)()->assertOk();
    Mail::assertQueued(SubmissionNotification::class, fn (SubmissionNotification $mail): bool => $mail->hasTo('info@pelda.hu'));
    Mail::assertNotQueued(SubmissionConfirmation::class);

    ($this->send)(['_website' => 'spam'])->assertOk();
    Mail::assertQueuedCount(1);
});

test('a placeholder of an unknown field stays as it is; the subject keeps to one line', function (): void {
    ($this->send)()->assertOk();
    $submission = Submission::query()->sole();

    expect(MailText::fill('{nev} – {ismeretlen}', $submission))->toBe('Kiss Anna – {ismeretlen}');

    app(FormService::class)->update($this->form, 'Állás', $this->form->fields, ['notify' => ['subject' => "Új\r\nBcc: x@y.hu"]], $this->developer);
    expect($this->form->fresh()->settings['notify']['subject'])->toBe('Új  Bcc: x@y.hu');
});

test('the list finds, filters, and opening a send marks it read', function (): void {
    ($this->send)()->assertOk();
    ($this->send)(['f' => ['nev' => ['last' => 'Nagy', 'first' => 'Béla'], 'email' => 'bela@pelda.hu']])->assertOk();
    $editor = User::factory()->create();

    $this->actingAs($editor)->get("/admin/forms/{$this->form->id}/submissions?q=Béla")
        ->assertInertia(fn ($page) => $page->component('forms/Submissions')->where('submissions.total', 1)->where('unread', 2));

    $bela = Submission::query()->where('search', 'like', '%Béla%')->sole();
    $this->actingAs($editor)->get("/admin/forms/submissions/{$bela->id}")->assertOk();
    expect($bela->fresh()->read_at)->not->toBeNull();

    $this->actingAs($editor)->get("/admin/forms/{$this->form->id}/submissions?filter=unread")
        ->assertInertia(fn ($page) => $page->where('submissions.total', 1));
});

test('the export is a CSV for Excel, with formulas made harmless', function (): void {
    ($this->send)(['f' => ['nev' => ['last' => '=HYPERLINK("http://rossz.hu")', 'first' => 'X']]])->assertOk();

    $csv = $this->actingAs(User::factory()->create())->get("/admin/forms/{$this->form->id}/submissions/export")->assertOk()->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}Dátum;Oldal;Név;E-mail-cím;Üzenet;Önéletrajz")
        ->toContain("'=HYPERLINK");
});

test('deleting sends removes their files too, and is logged', function (): void {
    $this->post($this->path, [
        '_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@pelda.hu', 'uzenet' => 'x', 'oneletrajz' => pdf()],
    ], ['Accept' => 'application/json'])->assertOk();
    $file = SubmissionFile::query()->sole();

    $this->actingAs(User::factory()->create())->delete("/admin/forms/{$this->form->id}/submissions", ['ids' => [$file->submission_id]])->assertRedirect();

    expect(Submission::query()->count())->toBe(0)
        ->and(SubmissionFile::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($file->path))->toBeFalse()
        ->and(DB::table('activity_log')->where('action', 'form.submissions_deleted')->exists())->toBeTrue();
});

test('the sends are for those with the right only', function (): void {
    ($this->send)()->assertOk();
    $submission = Submission::query()->sole();
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $author = User::factory()->role('semmi')->create();

    $this->actingAs($author)->get("/admin/forms/{$this->form->id}/submissions")->assertForbidden();
    $this->actingAs($author)->get("/admin/forms/submissions/{$submission->id}")->assertForbidden();
    $this->actingAs($author)->get("/admin/forms/{$this->form->id}/submissions/export")->assertForbidden();
    $this->actingAs($author)->put("/admin/forms/submissions/{$submission->id}", ['starred' => true])->assertForbidden();
    $this->actingAs($author)->delete("/admin/forms/{$this->form->id}/submissions", ['ids' => [$submission->id]])->assertForbidden();
});
