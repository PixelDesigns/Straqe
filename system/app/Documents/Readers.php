<?php

declare(strict_types=1);

namespace App\Documents;

use App\Core\Access\Person;
use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use App\Core\System\Value;
use App\Documents\Models\Acknowledgement;
use App\Documents\Models\Document;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Link;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Who confirmed that they read a document, and what of it is personal data. */
final readonly class Readers implements PersonalDataSource
{
    public function confirm(DocumentFile $file, Person $reader): void
    {
        // Pressed twice: the first moment is the one that counts.
        Acknowledgement::query()->insertOrIgnore([
            'id' => strtolower((string) Str::ulid()), 'document_id' => $file->document_id, 'release_id' => $file->release_id, 'file_id' => $file->id,
            'reader' => $reader->key(), 'name' => mb_substr($reader->name, 0, 120), 'email' => $reader->email === '' ? null : mb_strtolower($reader->email), 'created_at' => now(),
        ]);
    }

    public function of(DocumentFile $file, string $reader): ?Acknowledgement
    {
        return Acknowledgement::query()->where('file_id', $file->id)->where('reader', $reader)->first();
    }

    /** @return Collection<int, Acknowledgement> the latest first */
    public function list(string $documentId, int $limit = 10000): Collection
    {
        return Acknowledgement::query()->with(['release', 'file'])->where('document_id', $documentId)->latest()->orderByDesc('id')->limit($limit)->get();
    }

    /** @return list<string> those of the named people who have not read the current release */
    public function missing(Document $document): array
    {
        return $document->access !== DocumentAccess::PEOPLE || ! $document->acknowledge || $document->current_release_id === null ? []
            : array_values(array_diff(DocumentAccess::emails($document), Acknowledgement::query()->where('release_id', $document->current_release_id)->whereNotNull('email')->pluck('email')->map(Value::string(...))->all()));
    }

    public function label(): string
    {
        return (string) __('documents.privacy');
    }

    public function find(string $email): array
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            return [];
        }

        $title = fn (string $documentId): string => DocumentAccess::page($documentId, app()->getLocale())->title ?? $documentId;

        return [
            ...array_values(EmailMatch::on(Acknowledgement::query()->with(['release', 'file']), $email)->latest()->get()->map(fn (Acknowledgement $one): array => [
                'id' => $one->id, 'title' => __('documents.readers.read').': '.$title($one->document_id), 'date' => $one->created_at->format('Y-m-d H:i'),
                'fields' => [(string) __('documents.columns.version') => $one->release->version(), (string) __('documents.readers.name') => $one->name, (string) __('documents.readers.email') => (string) $one->email], 'files' => [],
            ])->all()),
            ...array_values(EmailMatch::on(Link::query(), $email)->latest()->get()->map(fn (Link $one): array => [
                'id' => $one->id, 'title' => __('documents.readers.link').': '.$title($one->document_id), 'date' => $one->created_at->format('Y-m-d H:i'),
                'fields' => [(string) __('documents.readers.email') => (string) $one->email, (string) __('documents.readers.note') => $one->note], 'files' => [],
            ])->all()),
        ];
    }

    public function erase(string $email): int
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? 0 : Value::int(EmailMatch::on(Acknowledgement::query(), $email)->delete()) + Value::int(EmailMatch::on(Link::query(), $email)->delete());
    }

    /** A link that still opens stays until it runs out. */
    public function purge(CarbonInterface $before): int
    {
        return Value::int(Acknowledgement::query()->where('created_at', '<', $before)->delete()) + Value::int(Link::query()->where('expires_at', '<', $before)->delete());
    }
}
