<?php

declare(strict_types=1);

namespace App\Documents;

use App\Content\Conditions\Conditions;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Access\Person;
use App\Core\Access\SignedIn;
use App\Documents\Models\Document;
use Closure;
use Illuminate\Http\Request;

/**
 * The one gate of the library: who may open a document. The page, the lists,
 * the download, the preview and the ZIP all ask here; a link made for
 * somebody (Links) is the only way around it.
 */
final class DocumentAccess
{
    public const string ALL = 'all';

    /** Anybody signed in, to the admin or with an account of a module. */
    public const string SIGNED_IN = 'signed_in';

    /** The users of the admin: papers of the staff. */
    public const string USERS = 'users';

    /** The e-mail addresses in access_data.emails, signed in. */
    public const string PEOPLE = 'people';

    /** Nobody but the holders of a link. */
    public const string LINK = 'link';

    public const array KINDS = [self::ALL, self::SIGNED_IN, self::PEOPLE, self::USERS, self::LINK];

    /** @var array<string, Closure(Document, list<Person>, Request): bool> kinds of other modules */
    private array $more = [];

    public function __construct(private readonly SignedIn $signedIn) {}

    /** @param Closure(Document, list<Person>, Request): bool $admits */
    public function register(string $kind, Closure $admits): void
    {
        $this->more[$kind] = $admits;
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return [...self::KINDS, ...array_keys($this->more)];
    }

    /** One of a module that is switched off now stays closed. */
    public function admits(Document $document, Request $request): bool
    {
        if ($document->access === self::ALL || $this->isEditor($request)) {
            return true;
        }

        $people = $this->signedIn->people($request);

        return match ($document->access) {
            self::SIGNED_IN => $people !== [],
            self::USERS => array_any($people, fn (Person $person): bool => $person->kind === 'user'),
            self::PEOPLE => array_any($people, fn (Person $person): bool => in_array(mb_strtolower($person->email), self::emails($document), true)),
            self::LINK => false,
            default => $people !== [] && isset($this->more[$document->access]) && $this->more[$document->access]($document, $people, $request),
        };
    }

    /** Whoever edits the documents opens each of them, drafts too. */
    public function isEditor(Request $request): bool
    {
        return $this->signedIn->user($request)?->hasCapability('entries.'.DocumentService::TYPE.'.view') === true;
    }

    /** @return list<string> */
    public static function emails(Document $document): array
    {
        $emails = $document->access_data['emails'] ?? [];

        return is_array($emails) ? array_values(array_filter($emails, is_string(...))) : [];
    }

    /**
     * A page of the document that is out: without one its files are not
     * either. The one in the language when there is.
     */
    public static function page(string $documentId, string $locale): ?Entry
    {
        $pages = Entry::query()->where('type', DocumentService::TYPE)->where('translation_group', $documentId)->where('status', EntryStatus::Published)
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))->whereNull('password')->get()
            // Closed by the display conditions of its page: only the page itself knows for whom.
            ->reject(fn (Entry $entry): bool => Conditions::has($entry->page['conditions'] ?? null, Conditions::ACCOUNT));

        return $pages->firstWhere('locale', $locale) ?? $pages->first();
    }
}
