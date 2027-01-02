<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Backup;
use App\Core\Backup\BackupCopies;
use App\Core\Backup\Destinations\DestinationException;
use App\Core\Backup\Destinations\Destinations;
use App\Core\Backup\Destinations\FtpDestination;
use App\Core\Backup\Destinations\S3Destination;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Where copies of the backups go (M14.3): the settings of each place, a try, and sending one again. */
final readonly class BackupDestinationController
{
    public function __construct(private Settings $settings, private FtpDestination $ftp) {}

    public function updateS3(Request $request, ActivityLogger $log): RedirectResponse
    {
        $on = $request->boolean('enabled') ? 'required' : 'nullable';
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'endpoint' => [$on, 'string', 'url:https', 'max:255', 'regex:#^https://[^/?\#@]+/?$#'],
            'region' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'bucket' => [$on, 'string', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'path' => ['nullable', 'string', 'max:200', 'regex:#^[A-Za-z0-9._/-]*$#', 'not_regex:#\.\.#'],
            'key' => [$on, 'string', 'max:200'],
            'secret' => ['nullable', 'string', 'max:500'],
        ], attributes: $this->names());
        $secret = Value::string($data['secret'] ?? '');

        if ($data['enabled'] && $secret === '' && $this->settings->string(S3Destination::SECRET) === '') {
            throw ValidationException::withMessages(['secret' => __('core.backups.secret_needed')]);
        }

        $this->settings->set([
            S3Destination::SETTING => array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : ($value ?? ''), collect($data)->except('secret')->all()),
            ...($secret === '' ? [] : [S3Destination::SECRET => $secret]),
        ]);

        return $this->saved($log);
    }

    public function updateFtp(Request $request, ActivityLogger $log): RedirectResponse
    {
        $on = $request->boolean('enabled') ? 'required' : 'nullable';
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'protocol' => ['required', Rule::in(FtpDestination::PROTOCOLS)],
            'host' => [$on, 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'username' => [$on, 'string', 'max:200'],
            'path' => ['nullable', 'string', 'max:300', 'regex:#^[A-Za-z0-9._/ -]*$#', 'not_regex:#\.\.#'],
            'password' => ['nullable', 'string', 'max:500'],
            'private_key' => ['nullable', 'string', 'max:20000'],
            'forget_key' => ['boolean'],
            'forget_fingerprint' => ['boolean'],
        ], attributes: $this->names());
        $before = $this->ftp->config();
        $host = trim(Value::string($data['host'] ?? ''));
        $password = Value::string($data['password'] ?? '');
        $key = trim(Value::string($data['private_key'] ?? ''));
        $moved = $host !== $before['host'] || Value::int($data['port']) !== $before['port'] || $data['protocol'] !== $before['protocol'];
        $storedPassword = $this->settings->string(FtpDestination::PASSWORD) !== '';
        $storedKey = $this->settings->string(FtpDestination::KEY) !== '' && ! $request->boolean('forget_key');

        // The stored password never goes to another server by itself: whoever changes the server has to know it.
        if ($data['enabled'] && $password === '' && $key === '' && ($moved || ! ($storedPassword || ($storedKey && $data['protocol'] === 'sftp')))) {
            throw ValidationException::withMessages(['password' => __($moved && ($storedPassword || $storedKey) ? 'core.backups.password_again' : 'core.backups.secret_needed')]);
        }

        $this->settings->set([
            FtpDestination::SETTING => [
                'enabled' => (bool) $data['enabled'],
                'protocol' => $data['protocol'],
                'host' => $host,
                'port' => Value::int($data['port']),
                'username' => trim(Value::string($data['username'] ?? '')),
                'path' => trim(Value::string($data['path'] ?? '')),
                'fingerprint' => $moved || $request->boolean('forget_fingerprint') ? '' : $before['fingerprint'],
            ],
            ...($password !== '' || $moved ? [FtpDestination::PASSWORD => $password] : []),
            ...($key !== '' || $moved || $request->boolean('forget_key') ? [FtpDestination::KEY => $key] : []),
        ]);

        return $this->saved($log);
    }

    /** A small file there and back, with the settings as they are stored. */
    public function test(string $destination, Destinations $destinations): JsonResponse
    {
        $place = $destinations->find($destination);
        abort_if($place === null, 404);

        if (! $place->isEnabled()) {
            return response()->json(['ok' => false, 'message' => __('core.backups.test_first')]);
        }

        try {
            $place->test();
        } catch (DestinationException $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()]);
        }

        return response()->json(['ok' => true, 'message' => __('core.backups.test_ok')]);
    }

    public function send(Backup $backup, string $destination, BackupCopies $copies, Destinations $destinations): RedirectResponse
    {
        abort_unless($backup->status === 'done' && isset($destinations->enabled()[$destination]) && ($backup->remote[$destination]['status'] ?? null) !== 'running', 409);
        $copies->send($backup, $destination);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.backups.sending')]);

        return back();
    }

    private function saved(ActivityLogger $log): RedirectResponse
    {
        $log->log('settings.updated', meta: ['section' => 'backup_destinations']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    /** @return array<string, string> */
    private function names(): array
    {
        /** @var array<string, string> */
        return __('core.backups.fields');
    }
}
