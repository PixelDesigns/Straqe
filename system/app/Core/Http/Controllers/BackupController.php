<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Backup;
use App\Core\Backup\BackupArchive;
use App\Core\Backup\BackupPassword;
use App\Core\Backup\BackupRestore;
use App\Core\Backup\BackupService;
use App\Core\Backup\BackupStorage;
use App\Core\Backup\Destinations\CloudDestination;
use App\Core\Backup\Destinations\Destinations;
use App\Core\Backup\Destinations\FtpDestination;
use App\Core\Backup\Destinations\S3Destination;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** System → Tools → Backups (M14.1): the list, a backup now, download, delete and the schedule. */
final readonly class BackupController
{
    /** Largest backup that can be uploaded. */
    private const int MAX_UPLOAD = 4 * 1024 * 1024 * 1024;

    public function __construct(private BackupService $backups, private Settings $settings) {}

    public function index(S3Destination $s3, FtpDestination $ftp, Destinations $destinations): Response
    {
        return Inertia::render('system/Backups', [
            'backups' => Backup::query()->with('creator:id,name')->latest('created_at')->latest('id')->limit(100)->get()->map(fn (Backup $backup): array => [
                'id' => $backup->id,
                'kind' => $backup->kind,
                'status' => $backup->status,
                'size' => $backup->size,
                'error' => $backup->error,
                'phase' => $backup->state['phase'] ?? null,
                'progress' => $this->progress($backup),
                'by' => $backup->creator?->name,
                'remote' => array_map(fn (array $note): array => ['status' => $note['status'] ?? 'failed', 'error' => $note['error'] ?? null], $backup->remote ?? []),
                'created_at' => $backup->created_at->toIso8601String(),
                'finished_at' => $backup->finished_at?->toIso8601String(),
            ]),
            'schedule' => [
                'schedule' => $this->settings->string('backup.schedule'),
                'keep' => $this->settings->integer('backup.keep'),
                'encrypted' => app(BackupPassword::class)->isSet(),
            ],
            // A backup holds everything twice for a while: the space left matters.
            'free' => ($free = @disk_free_space(storage_path())) === false ? null : (int) $free,
            // Never the secrets themselves, only whether there is one.
            'destinations' => [
                's3' => [...$s3->config(), 'has_secret' => $this->settings->string(S3Destination::SECRET) !== ''],
                ...array_map(fn (CloudDestination $cloud): array => [...$cloud->config(), 'has_secret' => $cloud->hasSecret(), 'connected' => $cloud->isConnected(), 'redirect' => BackupCloudController::address($cloud->key())], $destinations->clouds()),
                'ftp' => [...$ftp->config(), 'has_password' => $this->settings->string(FtpDestination::PASSWORD) !== '', 'has_key' => $this->settings->string(FtpDestination::KEY) !== ''],
            ],
            'can' => ['restore' => request()->user()?->hasCapability('backups.restore') === true],
            // A restore that failed: what went wrong (the state stays until the next one).
            'restore' => ($state = BackupRestore::read()) !== null && ($state['status'] ?? null) === 'failed' ? ['file' => $state['file'] ?? '', 'error' => $state['error'] ?? ''] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $backup = $this->backups->start(Backup::MANUAL, $this->user($request));
        Inertia::flash('toast', $backup === null
            ? ['type' => 'error', 'message' => __('core.backups.busy')]
            : ['type' => 'success', 'message' => __('core.backups.started')]);

        return back();
    }

    public function download(Backup $backup, ActivityLogger $log): BinaryFileResponse
    {
        $path = $this->backups->path($backup);
        abort_unless($backup->status === 'done' && is_file($path), 404);
        $log->log('backup.downloaded', meta: ['file' => $backup->file]);

        return response()->download($path, (string) $backup->file, ['Content-Type' => 'application/zip']);
    }

    public function destroy(Request $request, Backup $backup): RedirectResponse
    {
        abort_if($backup->isActive(), 409);
        $this->backups->delete($backup, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.backups.deleted')]);

        return back();
    }

    /**
     * A backup back (M14.2): only with the password typed again. The answer
     * is the token of the page that shows how it goes, because the admin
     * itself is closed while the database changes.
     */
    public function restore(Request $request, Backup $backup, BackupRestore $restore): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        abort_unless($backup->status === 'done', 404);

        if (! Hash::check($request->string('password')->toString(), $this->user($request)->password)) {
            throw ValidationException::withMessages(['password' => __('core.restore.password')]);
        }

        try {
            $token = $restore->start($backup, $this->user($request));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['backup' => __('core.restore.invalid.'.$exception->getMessage())]);
        }

        if ($token === null) {
            throw ValidationException::withMessages(['backup' => __('core.restore.busy')]);
        }

        return response()->json(['token' => $token]);
    }

    /** How the restore goes: no sign-in, the token is the key (the users table may be half back). */
    public function status(string $token): JsonResponse
    {
        $state = BackupRestore::read();
        abort_unless($state !== null && is_string($state['token'] ?? null) && hash_equals($state['token'], $token), 404);

        return response()->json([
            'status' => $state['status'],
            'phase' => $state['phase'],
            'progress' => $state['status'] === 'done' ? 100 : BackupRestore::progress($state),
            'error' => $state['error'] ?? null,
        ]);
    }

    /** A backup ZIP from the computer, in pieces (M14.2): the host's upload limit does not matter. */
    public function upload(Request $request, BackupStorage $storage): JsonResponse
    {
        $request->validate(['offset' => ['required', 'integer', 'min:0']]);
        $path = $storage->root().'/upload-'.$this->user($request)->id.'.part';
        File::ensureDirectoryExists($storage->root());
        $offset = $request->integer('offset');
        $chunk = (string) $request->getContent();

        if ($offset === 0) {
            File::delete($path);
        }

        clearstatcache(true, $path);
        $size = is_file($path) ? (int) filesize($path) : 0;

        if ($offset !== $size || $size + strlen($chunk) > self::MAX_UPLOAD) {
            throw ValidationException::withMessages(['file' => __('core.restore.upload')]);
        }

        if (file_put_contents($path, $chunk, FILE_APPEND | LOCK_EX) !== strlen($chunk)) {
            throw ValidationException::withMessages(['file' => __('core.restore.upload')]);
        }

        @chmod($path, 0600);

        return response()->json(['received' => $size + strlen($chunk)]);
    }

    public function uploaded(Request $request, BackupStorage $storage, ActivityLogger $log): RedirectResponse
    {
        $part = $storage->root().'/upload-'.$this->user($request)->id.'.part';
        $checked = BackupArchive::check($part, app(BackupPassword::class)->get());

        if (is_string($checked)) {
            File::delete($part);

            throw ValidationException::withMessages(['file' => __('core.restore.invalid.'.$checked)]);
        }

        $backup = Backup::query()->create(['kind' => Backup::UPLOADED, 'status' => 'done', 'created_by' => $this->user($request)->id]);
        $backup->file = 'cms-feltoltott-'.now()->format('Ymd-His').'-'.strtolower(substr($backup->id, -6)).'.zip';
        rename($part, $storage->path($backup));
        $backup->size = (int) filesize($storage->path($backup));
        $backup->finished_at = now()->toImmutable();
        $backup->save();
        $log->log('backup.uploaded', meta: ['file' => $backup->file]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.restore.uploaded')]);

        return back();
    }

    public function schedule(Request $request, ActivityLogger $log): RedirectResponse
    {
        $data = $request->validate([
            'schedule' => ['required', Rule::in(['off', 'daily', 'weekly'])],
            'keep' => ['required', 'integer', 'min:1', 'max:60'],
            // Empty: as it was. The password itself never goes back to the browser.
            'password' => ['nullable', 'string', 'min:12', 'max:200'],
            'remove_password' => ['boolean'],
        ]);
        $this->settings->set(['backup.schedule' => $data['schedule'], 'backup.keep' => Value::int($data['keep'])]);

        if ($request->boolean('remove_password')) {
            $this->settings->set([BackupPassword::SETTING => '']);
        } elseif (is_string($data['password'] ?? null) && $data['password'] !== '') {
            $this->settings->set([BackupPassword::SETTING => $data['password']]);
        }

        $this->backups->prune();
        $log->log('settings.updated', meta: ['section' => 'backups']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /** About how far it is: the tables first, then the files. */
    private function progress(Backup $backup): ?int
    {
        $state = $backup->state ?? [];

        return match ($state['phase'] ?? null) {
            'database' => (int) round(50 * Value::int($state['table'] ?? 0) / max(1, count((array) ($state['tables'] ?? [])))),
            'files' => 50 + (int) round(45 * Value::int($state['file'] ?? 0) / max(1, Value::int($state['total'] ?? 1))),
            'finish' => 95,
            default => $backup->isActive() ? 0 : null,
        };
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
