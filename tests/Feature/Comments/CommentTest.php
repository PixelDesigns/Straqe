<?php

declare(strict_types=1);

use App\Comments\CommentData;
use App\Comments\Mail\NewComment;
use App\Comments\Mail\ReplyToComment;
use App\Comments\Models\Comment;
use App\Content\Entries\EntryService;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Privacy\PersonalData;
use App\Core\Settings\Settings;
use App\Rendering\Cache\PageCache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    File::deleteDirectory(config()->string('cms.page_cache'));
    Mail::fake();
    RateLimiter::clear('comment:127.0.0.1');
    app(Settings::class)->set(['mail.from_address' => 'iroda@pelda.hu']);
    $this->editor = User::factory()->create();
    $this->post = tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('post'), 'Első bejegyzés', User::factory()->developer()->create()),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save(),
    );
    $this->path = '/'.ltrim((string) $this->post->fresh()->path, '/');
    $this->send = fn (array $data = []) => $this->post($this->path, [
        '_embed' => 'comments:'.$this->post->id, 'name' => 'Kiss Anna', 'email' => 'Anna@Pelda.hu', 'body' => "Jó cikk!\n\nKöszönöm.", '_elapsed' => '8000', ...$data,
    ]);
});

afterEach(fn () => File::deleteDirectory(config()->string('cms.page_cache')));

test('a blog post shows the comment form; a comment waits for approval and the site is told', function (): void {
    $this->get($this->path)->assertOk()->assertSee('id="hozzaszolasok"', false)->assertSee('name="_embed" value="comments:'.$this->post->id.'"', false);

    ($this->send)(['notify' => '1'])->assertRedirect($this->path.'?kuldve='.rawurlencode('comments:'.$this->post->id));

    $comment = Comment::query()->sole();
    expect($comment->status)->toBe(Comment::PENDING)
        ->and($comment->email)->toBe('anna@pelda.hu')
        ->and($comment->notify)->toBeTrue()
        ->and(strlen((string) $comment->token))->toBe(40);
    Mail::assertQueued(NewComment::class, fn (NewComment $mail): bool => $mail->hasTo('iroda@pelda.hu'));

    $this->get($this->path.'?kuldve='.rawurlencode('comments:'.$this->post->id))->assertSee('jóváhagyás után jelenik meg', false);
    // Not approved yet: nobody sees it.
    $this->get($this->path)->assertDontSee('Jó cikk!');
});

test('robots get the thanks but nothing is kept; a wrong field comes back with the values', function (): void {
    ($this->send)(['_website' => 'http://spam.example'])->assertRedirect();
    ($this->send)(['_elapsed' => '400'])->assertRedirect();
    ($this->send)(['body' => 'http://a.hu http://b.hu http://c.hu'])->assertRedirect();
    expect(Comment::query()->count())->toBe(0);

    RateLimiter::clear('comment:127.0.0.1');
    ($this->send)(['email' => 'nem-email', 'body' => '<b>Szia</b>'])->assertStatus(422)
        ->assertSee('aria-invalid="true" aria-describedby="hozzaszolas-hiba-email"', false)
        ->assertSee('&lt;b&gt;Szia&lt;/b&gt;', false);
    expect(Comment::query()->count())->toBe(0);
});

test('an approved comment shows in its thread, escaped, and the stored page is cleared', function (): void {
    ($this->send)(['body' => '<script>alert(1)</script> Szuper']);
    $comment = Comment::query()->sole();
    $this->get($this->path)->assertOk();
    expect(app(PageCache::class)->count())->toBe(1);

    $this->actingAs($this->editor)->post("/admin/comments/{$comment->id}/approve")->assertRedirect();
    expect(app(PageCache::class)->count())->toBe(0);

    $html = $this->get($this->path)->getContent();
    expect($html)->toContain('<strong>Kiss Anna</strong>')->toContain('&lt;script&gt;alert(1)&lt;/script&gt; Szuper')->not->toContain('<script>alert(1)')
        ->and($html)->not->toContain('anna@pelda.hu');
});

test('a reply goes one level deep, and the writer is told only when they asked', function (): void {
    ($this->send)(['notify' => '1']);
    $root = Comment::query()->sole();
    $this->actingAs($this->editor)->post("/admin/comments/{$root->id}/approve");

    // A visitor's reply to it waits; approving it tells Anna.
    RateLimiter::clear('comment:127.0.0.1');
    ($this->send)(['name' => 'Béla', 'email' => 'bela@pelda.hu', 'body' => 'Egyetértek', 'parent' => $root->id]);
    $reply = Comment::query()->where('name', 'Béla')->sole();
    expect($reply->parent_id)->toBe($root->id);
    Mail::assertNotQueued(ReplyToComment::class);
    $this->actingAs($this->editor)->post("/admin/comments/{$reply->id}/approve");
    Mail::assertQueued(ReplyToComment::class, fn (ReplyToComment $mail): bool => $mail->hasTo('anna@pelda.hu') && $mail->replyId === $reply->id);
    expect((new ReplyToComment($reply->id))->render())->toContain('Egyetértek')->toContain('/hozzaszolas/leiratkozas/'.$root->token)
        ->and((new NewComment($reply->id))->render())->toContain('bela@pelda.hu');

    // An answer to the reply stays in the same thread; the site answers at once.
    $this->actingAs($this->editor)->post("/admin/comments/{$reply->id}/reply", ['body' => 'Köszönjük mindkettőtöknek!'])->assertRedirect();
    $staff = Comment::query()->whereNotNull('user_id')->sole();
    expect($staff->parent_id)->toBe($root->id)->and($staff->status)->toBe(Comment::APPROVED);
    $this->get($this->path)->assertSee('a webhely csapata');

    // "Stop these e-mails".
    $this->get('/hozzaszolas/leiratkozas/'.$root->token)->assertOk()->assertSee('nem küldünk több értesítést');
    expect($root->fresh()->notify)->toBeFalse();
});

test('deleting a comment keeps its replies; the e-mail address finds, exports and erases them', function (): void {
    ($this->send)();
    $root = Comment::query()->sole();
    $this->actingAs($this->editor)->post("/admin/comments/{$root->id}/approve");
    $this->actingAs($this->editor)->post("/admin/comments/{$root->id}/reply", ['body' => 'Válasz']);

    $found = app(PersonalData::class)->find('anna@pelda.hu');
    expect($found['comments']['items'])->toHaveCount(1)
        ->and($found['comments']['items'][0]['fields']['Hozzászólás'])->toBe("Jó cikk!\n\nKöszönöm.");

    expect(app(PersonalData::class)->erase('anna@pelda.hu')['comments'])->toBe(1)
        ->and(Comment::query()->sole()->parent_id)->toBeNull();
});

test('the moderation is for those with the right only', function (): void {
    ($this->send)();
    $comment = Comment::query()->sole();
    Role::query()->forceCreate(['key' => 'semmi', 'name' => 'Semmi', 'capabilities' => [], 'requires_two_factor' => false]);
    $nobody = User::factory()->role('semmi')->create();

    $this->actingAs($nobody)->get('/admin/comments')->assertForbidden();
    foreach (['approve', 'hold', 'spam'] as $action) {
        $this->actingAs($nobody)->post("/admin/comments/{$comment->id}/{$action}")->assertForbidden();
    }
    $this->actingAs($nobody)->post("/admin/comments/{$comment->id}/reply", ['body' => 'x'])->assertForbidden();
    $this->actingAs($nobody)->delete("/admin/comments/{$comment->id}")->assertForbidden();

    $this->actingAs($this->editor)->get('/admin/comments')->assertOk()
        ->assertInertia(fn ($page) => $page->component('comments/Index')->where('comments.data.0.name', 'Kiss Anna')->where('counts.pending', 1));
});

test('a page that is not a blog post has no comments, and none can be sent to it', function (): void {
    $page = tap(
        app(EntryService::class)->create(app(SchemaRepository::class)->get()->type('page'), 'Rólunk', User::factory()->developer()->create()),
        fn (Entry $entry) => $entry->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subHour()])->save(),
    );

    $this->get('/'.ltrim((string) $page->fresh()->path, '/'))->assertOk()->assertDontSee('id="hozzaszolasok"', false);
    $this->post('/'.ltrim((string) $page->fresh()->path, '/'), ['_embed' => 'comments:'.$page->id, 'name' => 'X', 'email' => 'x@y.hu', 'body' => 'x', '_elapsed' => '9000'])->assertNotFound();
});

test('the e-mail address is asked only for the notice; spam goes after a month', function (): void {
    ($this->send)(['email' => ''])->assertRedirect();
    expect(Comment::query()->sole()->email)->toBe('');

    RateLimiter::clear('comment:127.0.0.1');
    ($this->send)(['email' => '', 'notify' => '1'])->assertStatus(422)->assertSee('aria-describedby="hozzaszolas-hiba-email"', false);
    expect(Comment::query()->count())->toBe(1);

    // No address: nobody's data to find, and it is not everybody's who left it empty.
    expect(app(PersonalData::class)->find('')['comments']['items'])->toBe([]);

    $spam = Comment::query()->sole();
    $spam->forceFill(['status' => Comment::SPAM])->save();
    $this->travel(CommentData::SPAM_DAYS + 1)->days();
    expect(app(CommentData::class)->forgetSpam())->toBe(1)->and(Comment::query()->count())->toBe(0);
});
