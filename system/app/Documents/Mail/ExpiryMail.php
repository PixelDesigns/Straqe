<?php

declare(strict_types=1);

namespace App\Documents\Mail;

use App\Content\Locales;
use App\Core\Mail\QueuedMail;
use App\Documents\DocumentService;
use App\Documents\Expiry;
use App\Documents\Models\Document;
use App\Documents\Storefront\DocumentMarkup;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the site: documents that run out soon, or did. */
class ExpiryMail extends QueuedMail
{
    /** @param list<string> $documentIds */
    public function __construct(public array $documentIds) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('documents.expiry.subject'));
    }

    public function content(): Content
    {
        $locale = app(Locales::class)->default();
        $rows = [];

        foreach (Document::query()->whereKey($this->documentIds)->whereNotNull('valid_until')->orderBy('valid_until')->get() as $document) {
            $entry = Expiry::entry($document, $locale);

            if ($entry !== null && $document->valid_until !== null) {
                $rows[] = ['title' => $entry->title, 'date' => DocumentMarkup::date($document->valid_until), 'url' => route('content.edit', [DocumentService::TYPE, $entry->id])];
            }
        }

        // All of them were deleted meanwhile.
        return $rows === [] ? throw new ModelNotFoundException : new Content(markdown: 'documents.mail-expiry', with: ['rows' => $rows]);
    }
}
