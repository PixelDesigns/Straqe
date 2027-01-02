<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Backup\Destinations\DestinationException;
use App\Core\Backup\Destinations\Destinations;
use App\Core\Backup\Jobs\CopyBackup;
use App\Core\Backup\Jobs\DeleteCopy;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The copies of the backups in other places (M14.3): every finished manual
 * and scheduled backup goes to each place switched on, and is deleted there
 * together with the local one.
 */
final readonly class BackupCopies
{
    /** A step that fails because of the network is tried this many times in a row. */
    private const int TRIES = 4;

    public function __construct(private Destinations $destinations, private BackupStorage $storage) {}

    /** The safety backup before a restore stays here: it is for a quick way back. */
    public function start(Backup $backup): void
    {
        if (! in_array($backup->kind, [Backup::MANUAL, Backup::SCHEDULED], true)) {
            return;
        }

        foreach (array_keys($this->destinations->enabled()) as $key) {
            $this->send($backup, $key);
        }
    }

    public function send(Backup $backup, string $destination): void
    {
        $this->note($backup, $destination, ['status' => 'running', 'state' => []]);
        CopyBackup::dispatch($backup->id, $destination);
    }

    /** One piece; true when it is over, well or not. */
    public function step(Backup $backup, string $key, float $deadline): bool
    {
        $destination = $this->destinations->find($key);
        $note = $backup->remote[$key] ?? null;

        if ($destination === null || ! is_array($note) || ($note['status'] ?? null) !== 'running' || $backup->file === null) {
            return true;
        }

        try {
            $result = $destination->upload($this->storage->path($backup), $backup->file, Value::map($note['state'] ?? null), $deadline);
        } catch (Throwable $exception) {
            $tries = Value::int($note['tries'] ?? 0) + 1;

            // The network or a busy server: a few more tries before giving up.
            if ($exception instanceof DestinationException && $exception->transient && $tries < self::TRIES) {
                $this->note($backup, $key, [...$note, 'tries' => $tries]);

                return false;
            }

            $this->note($backup, $key, ['status' => 'failed', 'error' => $exception instanceof DestinationException ? $exception->getMessage() : (string) __('core.backups.remote_errors.unknown')]);

            if (! $exception instanceof DestinationException) {
                report($exception);
            }

            return true;
        }

        // Begun again because the other side forgot it: not for ever.
        if (! $result['done'] && $result['state'] === []) {
            $tries = Value::int($note['tries'] ?? 0) + 1;
            $this->note($backup, $key, $tries < self::TRIES
                ? ['status' => 'running', 'state' => [], 'tries' => $tries]
                : ['status' => 'failed', 'error' => (string) __('core.backups.remote_errors.refused')]);

            return $tries >= self::TRIES;
        }

        $this->note($backup, $key, $result['done'] ? ['status' => 'done', 'at' => now()->toIso8601String()] : ['status' => 'running', 'state' => $result['state']]);

        return $result['done'];
    }

    /** The step was killed by the host: told, so it can be sent again. */
    public function interrupted(Backup $backup, string $key): void
    {
        if (($backup->remote[$key]['status'] ?? null) === 'running') {
            $this->note($backup, $key, ['status' => 'failed', 'error' => (string) __('core.backups.remote_errors.unknown')]);
        }
    }

    public function forget(Backup $backup): void
    {
        foreach (array_keys($backup->remote ?? []) as $key) {
            if ($backup->file !== null) {
                DeleteCopy::dispatch((string) $key, $backup->file);
            }
        }
    }

    /**
     * Two places can be written at the same time: each changes only its own note.
     *
     * @param  array<string, mixed>  $note
     */
    private function note(Backup $backup, string $key, array $note): void
    {
        DB::transaction(function () use ($backup, $key, $note): void {
            $fresh = Backup::query()->lockForUpdate()->find($backup->id);

            if ($fresh !== null) {
                $fresh->remote = [...($fresh->remote ?? []), $key => $note];
                $fresh->save();
                $backup->remote = $fresh->remote;
            }
        });
    }
}
