<?php

declare(strict_types=1);

namespace App\Core\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Backup\Destinations\CloudDestination;
use App\Core\Backup\Destinations\DestinationException;
use App\Core\Backup\Destinations\Destinations;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Google Drive and Dropbox for the backups (M14.4): the site's own client, then signing in to the account. */
final readonly class BackupCloudController
{
    /** The sign-in has to come back in this time. */
    private const int MINUTES = 15;

    public function __construct(private Destinations $destinations, private ActivityLogger $log) {}

    public function update(Request $request, string $cloud): RedirectResponse
    {
        $place = $this->cloud($cloud);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'client_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9._-]+$/'],
            'client_secret' => ['nullable', 'string', 'max:500'],
        ], attributes: ['client_id' => __('core.backups.fields.client_id'), 'client_secret' => __('core.backups.fields.client_secret')]);
        $secret = trim(Value::string($data['client_secret'] ?? ''));

        if ($secret === '' && (! $place->hasSecret() || $data['client_id'] !== $place->config()['client_id'])) {
            throw ValidationException::withMessages(['client_secret' => __('core.backups.secret_needed')]);
        }

        $place->configure((bool) $data['enabled'], Value::string($data['client_id']), $secret);
        $this->log->log('settings.updated', meta: ['section' => 'backup_destinations']);

        return $this->told('success', (string) __('core.settings_saved'));
    }

    /** To the service's own page, with a one-time word that only this session knows. */
    public function connect(Request $request, string $cloud): Response
    {
        $place = $this->cloud($cloud);
        abort_unless($place->config()['client_id'] !== '' && $place->hasSecret(), 409);
        $state = Str::random(40);
        $request->session()->put('backup_oauth', ['cloud' => $cloud, 'state' => $state, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);

        return Inertia::location($place->authorizeUrl(self::address($cloud), $state));
    }

    public function callback(Request $request, string $cloud): RedirectResponse
    {
        $place = $this->cloud($cloud);
        $expected = $request->session()->pull('backup_oauth');
        $state = $request->query('state');
        $code = $request->query('code');

        if (! is_array($expected) || $expected['cloud'] !== $cloud || $expected['until'] < now()->getTimestamp() || ! is_string($state) || ! hash_equals(Value::string($expected['state']), $state)) {
            return $this->told('error', (string) __('core.backups.cloud.expired'));
        }

        if (! is_string($code) || $code === '') {
            return $this->told('error', (string) __('core.backups.cloud.refused'));
        }

        try {
            $place->connect($code, self::address($cloud));
        } catch (DestinationException $exception) {
            return $this->told('error', $exception->getMessage());
        }

        $this->log->log('backup.connected', meta: ['place' => $cloud]);

        return $this->told('success', (string) __('core.backups.cloud.connected'));
    }

    public function disconnect(string $cloud): RedirectResponse
    {
        $this->cloud($cloud)->disconnect();
        $this->log->log('backup.disconnected', meta: ['place' => $cloud]);

        return $this->told('success', (string) __('core.backups.cloud.disconnected'));
    }

    /** Where the service sends the person back: to be given to it letter by letter. */
    public static function address(string $cloud): string
    {
        return route('system.backups.cloud.callback', ['cloud' => $cloud]);
    }

    private function cloud(string $key): CloudDestination
    {
        return $this->destinations->clouds()[$key] ?? abort(404);
    }

    private function told(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->route('system.backups');
    }
}
