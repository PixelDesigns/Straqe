<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use App\Core\Settings\Settings;
use Closure;
use ZipArchive;

/**
 * The privacy tools (M10.4): the sources of personal data the modules
 * report, a person's data by e-mail address, its export and its erasure,
 * and the automatic deletion after the kept months of each source.
 */
final class PersonalData
{
    public const array RETENTION_MONTHS = [0, 6, 12, 24, 36];

    /** @var array<string, Closure(): PersonalDataSource> */
    private array $sources = [];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  Closure(): PersonalDataSource  $source  made only when needed
     * @param  int  $months  how long it keeps its items until the site says otherwise (0: for ever)
     */
    public function register(string $key, Closure $source, int $months = 0): void
    {
        $this->sources[$key] = $source;
        $this->settings->define("privacy.retention.{$key}", $months);
    }

    /** @return array<string, PersonalDataSource> */
    public function sources(): array
    {
        return array_map(fn (Closure $source): PersonalDataSource => $source(), $this->sources);
    }

    /** The months a source keeps its items; 0 is for ever. */
    public function retention(string $key): int
    {
        $months = $this->settings->integer("privacy.retention.{$key}");

        return in_array($months, self::RETENTION_MONTHS, true) ? $months : 0;
    }

    /** @return array<string, array{label: string, items: list<array{id: string, title: string, date: string, fields: array<string, string>, files: list<array{name: string, path: string}>}>}> */
    public function find(string $email): array
    {
        return array_map(fn (PersonalDataSource $source): array => ['label' => $source->label(), 'items' => $source->find(self::normal($email))], $this->sources());
    }

    /**
     * @param  bool  $record  false when an erasure is only repeated after a restore
     * @return array<string, int> how many items went, by source
     */
    public function erase(string $email, bool $record = true): array
    {
        // Remembered outside the database: an older backup would bring the person back (ErasureLedger).
        if ($record) {
            app(ErasureLedger::class)->record(self::normal($email));
        }

        return array_map(fn (PersonalDataSource $source): int => $source->erase(self::normal($email)), $this->sources());
    }

    /** @return array<string, int> */
    public function purge(): array
    {
        $deleted = [];

        foreach ($this->sources() as $key => $source) {
            $months = $this->retention($key);

            if ($months > 0) {
                $deleted[$key] = $source->purge(now()->subMonths($months));
            }
        }

        return $deleted;
    }

    /**
     * A ZIP for the person: a readable summary, the same as JSON (portability)
     * and the files they sent. The caller deletes the file after sending it.
     */
    public function export(string $email): string
    {
        $email = self::normal($email);
        $found = $this->find($email);
        $path = storage_path('app/private/privacy-'.bin2hex(random_bytes(8)).'.zip');
        @mkdir(dirname($path), 0755, true);

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('adatok.html', view('privacy.export', ['email' => $email, 'found' => $found, 'date' => now()])->render());
        $zip->addFromString('adatok.json', (string) json_encode([
            'email' => $email,
            'exported_at' => now()->toIso8601String(),
            'sources' => array_map(fn (array $source): array => [
                'label' => $source['label'],
                'items' => array_map(fn (array $item): array => [...$item, 'files' => array_column($item['files'], 'name')], $source['items']),
            ], $found),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        foreach ($found as $key => $source) {
            foreach ($source['items'] as $item) {
                foreach ($item['files'] as $file) {
                    if (is_file($file['path'])) {
                        // The name the person gave, but never a path of theirs.
                        $zip->addFile($file['path'], 'fajlok/'.$key.'/'.$item['id'].'/'.basename(str_replace('\\', '/', $file['name'])));
                    }
                }
            }
        }

        $zip->close();

        return $path;
    }

    private static function normal(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
