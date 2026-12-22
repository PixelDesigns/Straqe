<?php

declare(strict_types=1);

namespace App\Forms;

use App\Core\Http\ClientIp;
use App\Forms\Models\Submission;
use App\Forms\Models\SubmissionFile;
use App\Media\Uploads\FileTypes;
use finfo;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The files visitors send (D-083): the content has to match the name, they
 * get a random name, and they are kept outside the public folder.
 */
final class FormFiles
{
    public const string FOLDER = 'form-uploads';

    /** All the files visitors sent together, at most. */
    private const int TOTAL_BYTES = 2 * 1024 ** 3;

    private const int SENDS_PER_HOUR = 20;

    /** Whether this visitor may leave files now: not too many sends, and there is room. */
    public static function hasRoom(Request $request): bool
    {
        return RateLimiter::attempt('form-files:'.ClientIp::key($request), self::SENDS_PER_HOUR, fn (): bool => true, 3600) === true
            && (int) SubmissionFile::query()->sum('size') < self::TOTAL_BYTES;
    }

    /** Whether the file is really what its name says (spec 10). */
    public static function check(UploadedFile $file): bool
    {
        $extension = self::extension($file);
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! is_string($detected) || ! in_array($detected, FileTypes::mimes($extension), true)) {
            return false;
        }

        // libmagic finds a PDF after a script too: such a file is never needed.
        return $extension === 'txt' || preg_match('/<\?(php|=)/i', (string) file_get_contents($file->getRealPath(), length: 4096)) !== 1;
    }

    public function store(Submission $submission, string $field, UploadedFile $file): SubmissionFile
    {
        $extension = self::extension($file);
        $path = self::FOLDER.'/'.$submission->id.'/'.Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        return SubmissionFile::query()->create([
            'submission_id' => $submission->id,
            'field' => $field,
            'name' => mb_substr(self::safeName($file->getClientOriginalName()), 0, 255),
            'path' => $path,
            'mime' => FileTypes::mime($extension),
            'size' => (int) $file->getSize(),
        ]);
    }

    /** Removes the files of the sends; the rows go with the send itself. */
    public function forget(Submission $submission): void
    {
        Storage::disk('local')->deleteDirectory(self::FOLDER.'/'.$submission->id);
    }

    private static function extension(UploadedFile $file): string
    {
        $extension = Str::lower($file->getClientOriginalExtension());

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    /** What it is called for the person downloading it: no paths, no control characters. */
    private static function safeName(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', basename($name));

        return $name === '' ? 'fajl' : $name;
    }
}
