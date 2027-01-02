<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\SiteUrl;
use App\Core\Models\User;
use App\Documents\Mail\LinkMail;
use App\Documents\Models\Link;
use App\Documents\Storefront\DocumentPages;
use Illuminate\Support\Facades\Mail;

/**
 * Links that open one document until a day, for a partner without an
 * account. The address is signed, not kept: a copy of the database opens
 * nothing. Taking one back is a mark on its row.
 */
final readonly class Links
{
    public const int MAX_DAYS = 365;

    public function __construct(private DocumentService $documents, private PublicUrls $urls, private ActivityLogger $log) {}

    public function make(Entry $entry, User $user, string $note, ?string $email, int $days): Link
    {
        $this->documents->ensure($entry);
        $link = new Link()->forceFill([
            'document_id' => DocumentService::idOf($entry), 'note' => mb_substr(trim($note), 0, 190), 'email' => $email === null || $email === '' ? null : mb_strtolower($email),
            'locale' => $entry->locale, 'expires_at' => now()->addDays(min(self::MAX_DAYS, max(1, $days))), 'created_by' => $user->id,
        ]);
        $link->save();
        // The address of the reader is nobody's business in the log.
        $this->log->log('document.link_made', $entry, ['title' => $entry->title, 'days' => $days], $user);

        if ($link->email !== null) {
            Mail::to($link->email)->locale($link->locale)->queue(new LinkMail($link->id));
        }

        return $link;
    }

    public function revoke(Entry $entry, Link $link, User $user): void
    {
        if ($link->revoked_at === null) {
            $link->forceFill(['revoked_at' => now()])->save();
            $this->log->log('document.link_revoked', $entry, ['title' => $entry->title], $user);
        }
    }

    /** The page of it, absolute. */
    public function of(Link $link): string
    {
        return SiteUrl::to($this->path($link));
    }

    public function path(Link $link, string $rest = ''): string
    {
        return $this->urls->to('/'.DocumentPages::PATH.'/'.DocumentPages::LINK.'/'.self::token($link->id).($rest === '' ? '' : '/'.$rest), $link->locale);
    }

    /** Also one that has run out: whether it still opens is isOpen(). */
    public function find(string $token): ?Link
    {
        return preg_match('/^([0-9a-z]{26})-[0-9a-f]{40}$/', $token, $match) === 1 && hash_equals(self::token($match[1]), $token) ? Link::query()->find($match[1]) : null;
    }

    private static function token(string $id): string
    {
        return strtolower($id).'-'.substr(hash_hmac('sha256', 'document-link:'.strtolower($id), config()->string('app.key')), 0, 40);
    }
}
