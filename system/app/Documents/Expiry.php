<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Dashboard\DashboardCard;
use App\Core\Language\AdminLanguage;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteTime;
use App\Documents\Mail\ExpiryMail;
use App\Documents\Models\Document;
use Illuminate\Support\Facades\Mail;

/**
 * Documents with a last day: the site hears of each twice, a month before
 * and when it is over. Nothing is hidden: an expired declaration can still
 * be the one a visitor needs, and it says that it is expired.
 */
final readonly class Expiry
{
    private const int DAYS_BEFORE = 30;

    public function __construct(private Settings $settings, private SiteTime $time, private Locales $locales, private AdminLanguage $languages) {}

    /** Every night. */
    public function check(): void
    {
        $today = $this->today();
        $told = [];

        foreach (Document::query()->whereNotNull('valid_until')->where('valid_until', '<=', $this->limit())->get() as $document) {
            $state = $document->valid_until?->format('Y-m-d') < $today ? 'expired' : 'soon';

            // One that is not out (or has no file) needs no replacing.
            if ($document->warned !== $state && $document->current_release_id !== null && self::entry($document, $this->locales->default()) !== null) {
                $document->forceFill(['warned' => $state])->save();
                $told[] = $document->id;
            }
        }

        $to = $this->settings->string('mail.from_address');

        if ($told !== [] && $to !== '') {
            Mail::to($to)->locale($this->languages->ofAddress($to))->queue(new ExpiryMail($told));
        }
    }

    public function card(): ?DashboardCard
    {
        $documents = Document::query()->whereNotNull('current_release_id')->whereNotNull('valid_until')->where('valid_until', '<=', $this->limit())->orderBy('valid_until')->limit(100)->get();
        $rows = [];

        foreach ($documents as $document) {
            $entry = self::entry($document, $this->locales->default());

            if ($entry !== null) {
                $day = (string) $document->valid_until?->format('Y-m-d');
                $rows[] = ['label' => $entry->title, 'value' => $day < $this->today() ? (string) __('documents.expired') : $day, 'url' => route('content.edit', [DocumentService::TYPE, $entry->id], false)];
            }
        }

        return $rows === [] ? null : new DashboardCard((string) __('documents.expiry.card'), 'file-text', (string) count($rows), (string) __('documents.expiry.note'), route('content.index', DocumentService::TYPE, false), array_slice($rows, 0, 3));
    }

    /** The published page of it, in the language when there is one. */
    public static function entry(Document $document, string $locale): ?Entry
    {
        $entries = Entry::query()->where('type', DocumentService::TYPE)->where('translation_group', $document->id)->where('status', EntryStatus::Published)->get();

        return $entries->firstWhere('locale', $locale) ?? $entries->first();
    }

    private function today(): string
    {
        return substr($this->time->toInput(now()), 0, 10);
    }

    private function limit(): string
    {
        return now()->setTimezone($this->time->zone())->addDays(self::DAYS_BEFORE)->format('Y-m-d');
    }
}
