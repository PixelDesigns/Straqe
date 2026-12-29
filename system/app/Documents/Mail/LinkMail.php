<?php

declare(strict_types=1);

namespace App\Documents\Mail;

use App\Core\Mail\QueuedMail;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteTime;
use App\Documents\DocumentAccess;
use App\Documents\Links;
use App\Documents\Models\Link;
use App\Documents\Storefront\DocumentMarkup;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a partner: a document, open for them until a day. */
class LinkMail extends QueuedMail
{
    public function __construct(public string $linkId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('documents_public.link_mail.subject', ['title' => $this->title(), 'site' => app(Settings::class)->string('site.name')]));
    }

    public function content(): Content
    {
        $link = $this->link();

        return new Content(markdown: 'documents.mail-link', with: [
            'title' => $this->title(),
            'site' => app(Settings::class)->string('site.name'),
            'until' => DocumentMarkup::date($link->expires_at->setTimezone(app(SiteTime::class)->zone())),
            'url' => app(Links::class)->of($link),
        ]);
    }

    private function title(): string
    {
        // Put back to a draft, or taken back, before the letter went: it stays here.
        return DocumentAccess::page($this->link()->document_id, $this->link()->locale)->title ?? throw new ModelNotFoundException;
    }

    private function link(): Link
    {
        return Link::query()->whereNull('revoked_at')->findOrFail($this->linkId);
    }
}
