<?php

declare(strict_types=1);

use App\Content\Entries\EntryService;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Payments\Payment;
use App\Core\Payments\Payments;
use App\Core\Privacy\Disclosures;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Forms\FormService;
use App\Forms\Mail\SubmissionConfirmation;
use App\Forms\Mail\SubmissionNotification;
use App\Forms\Mail\SubmissionPaymentProblem;
use App\Forms\Models\Submission;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->developer = User::factory()->developer()->create();
    app(Settings::class)->set(['payments.gateways' => ['barion' => ['test' => true, 'payee' => 'bolt@example.com']], 'payments.barion_key' => 'barion-titok']);
    $forms = app(FormService::class);
    $this->form = $forms->create('Tanfolyam', $this->developer);
    $this->fields = [...$this->form->fields,
        ['key' => 'letszam', 'type' => 'number', 'label' => 'Létszám'],
        ['key' => 'ar', 'type' => 'calculation', 'label' => 'Részvételi díj', 'formula' => '{letszam} * 2490.4', 'suffix' => ' Ft'],
    ];
    $this->settings = [
        'success' => 'Várunk a tanfolyamon!',
        'notify' => ['enabled' => true, 'to' => 'iroda@example.com'],
        'confirm' => ['enabled' => true, 'field' => 'email'],
        'payment' => ['enabled' => true, 'currency' => 'HUF', 'field' => 'ar', 'amount' => '', 'gateways' => [], 'title' => 'Tanfolyam díja'],
    ];
    $forms->update($this->form, 'Tanfolyam', $this->fields, $this->settings, $this->developer);
    $page = app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Jelentkezés', $this->developer);
    $page->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour(), 'blocks' => [['id' => 'form01', 'type' => 'form', 'settings' => ['form' => $this->form->id], 'style' => []]]])->save();
    $this->path = $page->fresh()->path;
    $this->send = fn (string $people, array $changes = []) => $this->postJson($this->path, ['_embed' => 'form:'.$this->form->id, '_elapsed' => '9000',
        'f' => ['nev' => ['last' => 'Kiss', 'first' => 'Anna'], 'email' => 'anna@example.com', 'uzenet' => 'Jövünk.', 'letszam' => $people], ...$changes]);

    // Barion as it would answer.
    $this->barion = (object) ['status' => 'Prepared', 'total' => 4981, 'down' => false, 'refunds' => []];
    Http::fake(['api.test.barion.com/*' => function (Sent $sent) {
        if ($this->barion->down) {
            throw new ConnectionException('down');
        }

        if (str_ends_with($sent->url(), '/Payment/Start')) {
            return Http::response(['PaymentId' => str_repeat('a', 32), 'Errors' => []]);
        }

        if (str_ends_with($sent->url(), '/Payment/Refund')) {
            $this->barion->refunds[] = $sent['TransactionsToRefund'][0]['AmountToRefund'];

            return Http::response(['RefundedTransactions' => [['Status' => 'Succeeded']], 'Errors' => []]);
        }

        $ref = Payment::query()->value('ref');

        return Http::response(['Status' => $this->barion->status, 'PaymentRequestId' => $ref, 'Currency' => 'HUF', 'Total' => $this->barion->total, 'Errors' => [], 'Transactions' => [
            ['TransactionId' => 'fo', 'POSTransactionId' => $ref, 'Total' => $this->barion->total, 'Status' => 'Succeeded', 'RelatedId' => null],
        ]]);
    }]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a form is paid: kept first, told to the people only when the provider says it is paid', function (): void {
    // One provider: nothing to choose, but its statement is there.
    $this->get($this->path)->assertOk()->assertSee('H-EN-I-1064/2013')->assertSee('Teszt üzemmód')->assertDontSee('name="_pay"', false);
    ($this->send)('2')->assertOk()->assertJson(['ok' => true, 'redirect' => 'https://secure.test.barion.com/Pay?id='.str_repeat('a', 32)]);

    $submission = Submission::query()->sole();
    // 2 × 2490.4 = 4980.8, in whole forints.
    expect($submission->pay_status)->toBe('pending')->and($submission->pay_amount)->toBe(49_810_000);
    Http::assertSent(fn (Sent $sent): bool => $sent['Transactions'][0]['Total'] === 4981 && $sent['Transactions'][0]['Items'][0]['Name'] === 'Tanfolyam díja' && $sent['PayerHint'] === 'anna@example.com'
        && str_ends_with($sent['RedirectUrl'], "/fizetes/{$submission->pay_token}/vissza"));
    Mail::assertNothingQueued();

    // Coming back proves nothing.
    $this->get("/fizetes/{$submission->pay_token}/vissza")->assertRedirect("/fizetes/{$submission->pay_token}?allapot=1");
    $this->get("/fizetes/{$submission->pay_token}?allapot=1")->assertOk()->assertSee("Fizetendő: 4\u{a0}981\u{a0}Ft")->assertSee('Fizetek most')->assertDontSee('Várunk a tanfolyamon!');

    $this->barion->status = 'Succeeded';
    $this->get("/fizetes/{$submission->pay_token}/vissza");
    expect($submission->refresh()->pay_status)->toBe('paid')->and($submission->paid_at)->not->toBeNull();
    Mail::assertQueued(SubmissionNotification::class, 1);
    Mail::assertQueued(SubmissionConfirmation::class, 1);
    $this->get("/fizetes/{$submission->pay_token}?allapot=1")->assertSee('Várunk a tanfolyamon!')->assertSee(str_repeat('a', 32))->assertDontSee('Fizetek most')
        ->assertSee('"name":"purchase"', false)->assertDontSee('anna@example.com');

    // The same news again does nothing.
    $this->post('/fizetes-ertesites/barion?paymentId='.str_repeat('a', 32))->assertOk();
    Mail::assertQueuedCount(2);
    $this->get('/fizetes/'.str_repeat('b', 40))->assertNotFound();
});

test('nothing to pay: sent as any other form; the provider down: kept, to be paid later', function (): void {
    ($this->send)('0')->assertOk()->assertJson(['redirect' => null, 'message' => 'Várunk a tanfolyamon!']);
    expect(Submission::query()->sole()->pay_status)->toBeNull();
    Mail::assertQueued(SubmissionNotification::class, 1);
    Submission::query()->delete();

    $this->barion->down = true;
    $to = ($this->send)('1')->assertOk()->json('redirect');
    $submission = Submission::query()->sole();
    expect($to)->toBe("/fizetes/{$submission->pay_token}?allapot=hiba");
    $this->get($to)->assertSee('A fizetési oldal most nem érhető el.')->assertDontSee('ConnectionException');

    $this->barion->down = false;
    $this->post("/fizetes/{$submission->pay_token}", [], ['Sec-Fetch-Site' => 'cross-site'])->assertRedirect("/fizetes/{$submission->pay_token}");
    $this->post("/fizetes/{$submission->pay_token}")->assertRedirect('https://secure.test.barion.com/Pay?id='.str_repeat('a', 32));

    // No provider any more: nobody can send it for free.
    app(Settings::class)->set(['payments.barion_key' => '']);
    ($this->send)('1')->assertStatus(422)->assertJson(['ok' => false]);
    $this->get($this->path)->assertSee('Az online fizetés most nem elérhető.');
    expect(Submission::query()->count())->toBe(1);
});

test('the admin sees it, gives it back, and a wrong amount is told', function (): void {
    ($this->send)('2');
    $submission = Submission::query()->sole();
    $payment = Payment::query()->sole();
    $this->barion->status = 'Succeeded';
    $this->barion->total = 10;
    $this->post('/fizetes-ertesites/barion?paymentId='.$payment->provider_id)->assertOk();
    expect($submission->refresh()->pay_status)->toBe('pending');
    Mail::assertQueued(SubmissionPaymentProblem::class, fn (SubmissionPaymentProblem $mail): bool => str_contains($mail->render(), 'Más összeg'));

    $this->barion->total = 4981;
    $this->actingAs($this->developer)->post("/admin/payments/{$payment->id}/check")->assertSessionHasNoErrors();
    $this->get("/admin/forms/submissions/{$submission->id}")->assertInertia(fn ($page) => $page->where('submission.pay_status', 'paid')->where('submission.payments.0.remaining', '4981'));
    $this->get("/admin/forms/{$this->form->id}/submissions")->assertInertia(fn ($page) => $page->where('submissions.data.0.payment.status', 'paid'));
    expect($this->get("/admin/forms/{$this->form->id}/submissions/export")->streamedContent())->toContain('Kifizetve;4981;HUF');

    $this->actingAs(User::factory()->create(['role_id' => Role::query()->forceCreate(['key' => 'iro', 'name' => 'Író', 'capabilities' => ['forms.manage']])->id]))->post("/admin/payments/{$payment->id}/refund", ['amount' => '1'])->assertForbidden();
    $this->actingAs($this->developer)->post("/admin/payments/{$payment->id}/refund", ['amount' => '4981'])->assertSessionHasNoErrors();
    expect($submission->refresh()->pay_status)->toBe('refunded')->and($this->barion->refunds)->toBe([4981]);

    // Erased with the send.
    app(PersonalData::class)->erase('anna@example.com');
    expect(Submission::query()->count())->toBe(0)->and(app(Payments::class)->last('form', $submission->id))->toBeNull();
});

test('the settings: an amount and an e-mail field are needed; the provider is in the privacy list', function (): void {
    $save = fn (array $payment, ?array $fields = null) => app(FormService::class)->update($this->form, 'Tanfolyam', $fields ?? $this->fields, [...$this->settings, 'payment' => [...$this->settings['payment'], ...$payment]], $this->developer);
    expect(fn () => $save(['field' => '']))->toThrow(ValidationException::class)
        ->and(fn () => $save(['field' => 'uzenet']))->toThrow(ValidationException::class)
        ->and(fn () => $save([], array_values(array_filter($this->fields, fn (array $field): bool => $field['type'] !== 'email'))))->toThrow(ValidationException::class);
    $save(['field' => '', 'amount' => '1500']);
    app(Settings::class)->set(['payments.stripe_key' => 'sk_test_abc']);
    $this->get($this->path)->assertSee("Fizetendő: 1\u{a0}500\u{a0}Ft")->assertSee('name="_pay"', false)->assertSee('Stripe (bankkártya)');
    ($this->send)('0')->assertStatus(422)->assertJson(['message' => 'Válaszd ki, hogyan fizetsz.']);
    ($this->send)('0', ['_pay' => 'barion'])->assertOk();
    expect(Submission::query()->sole()->pay_amount)->toBe(15_000_000)
        ->and(array_column(app(Disclosures::class)->all()['services'], 'name'))->toContain('Barion');
});
