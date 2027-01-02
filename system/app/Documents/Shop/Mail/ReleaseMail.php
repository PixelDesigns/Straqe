<?php

declare(strict_types=1);

namespace App\Documents\Shop\Mail;

use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;
use App\Core\Mail\QueuedMail;
use App\Core\Settings\Settings;
use App\Documents\DocumentAccess;
use App\Documents\Models\Document;
use App\Documents\Models\Release;
use App\Documents\Shop\Models\Consent;
use App\Documents\Shop\Notices;
use App\Shop\Orders\Order;
use App\Shop\Storefront\ShopPages;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To a customer who asked for it: a document of what they bought has a new release. */
class ReleaseMail extends QueuedMail
{
    public function __construct(public string $consentId, public string $documentId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('documents_public.shop.mail.subject', ['title' => $this->title(), 'site' => app(Settings::class)->string('site.name')]));
    }

    public function content(): Content
    {
        $consent = $this->consent();
        $document = Document::query()->findOrFail($this->documentId);
        $release = Release::query()->findOrFail($document->current_release_id);
        $page = DocumentAccess::page($document->id, $consent->locale);
        $order = Order::query()->findOrFail($consent->order_id);
        $urls = app(PublicUrls::class);

        return new Content(markdown: 'documents.mail-release', with: [
            'title' => $this->title(),
            'version' => $release->version(),
            'note' => (string) $release->note,
            // One for buyers opens from the page of their order.
            'url' => SiteUrl::to($document->access === DocumentAccess::ALL && $page !== null ? (string) $urls->entry($page) : $urls->to('/'.ShopPages::ORDER.'/'.$order->token, $order->locale)),
            'number' => $order->number,
            'end' => app(Notices::class)->address($consent),
        ]);
    }

    private function title(): string
    {
        return DocumentAccess::page($this->documentId, $this->consent()->locale)->title ?? throw new ModelNotFoundException;
    }

    /** Withdrawn before the letter went: it does not go. */
    private function consent(): Consent
    {
        return Consent::query()->findOrFail($this->consentId);
    }
}
