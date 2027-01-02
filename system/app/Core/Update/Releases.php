<?php

declare(strict_types=1);

namespace App\Core\Update;

use App\Core\Install\Installation;
use App\Core\Language\AdminLanguage;
use App\Core\Models\User;
use App\Core\Notifications\UpdateAvailable;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * The releases of Straqe on GitHub (D-163): looked at once a week, told once,
 * and brought here for the Updater when somebody asks for it. What comes is
 * trusted by its signature only, like an uploaded package.
 */
final readonly class Releases
{
    private const string SETTING = 'system.release';

    private const int DAYS = 7;

    /** Fetched in one request: a slow hosting has to manage it in half a minute. */
    private const int SLICE = 4 * 1024 * 1024;

    public function __construct(private Settings $settings, private Updater $updater, private AdminLanguage $languages) {}

    public static function define(Settings $settings): void
    {
        $settings->define(self::SETTING, []);
    }

    /** @return array{version: string, notes: string, url: string, size: int}|null null when this is the newest */
    public function newer(): ?array
    {
        $saved = $this->saved();

        return version_compare($saved['version'], Installation::version(), '>')
            ? ['version' => $saved['version'], 'notes' => $saved['notes'], 'url' => $saved['url'], 'size' => $saved['size']]
            : null;
    }

    /** When it was last looked at (Unix time), 0 for never. */
    public function checkedAt(): int
    {
        return $this->saved()['checked_at'];
    }

    /** From the nightly work. When GitHub cannot be asked, it is tried again the next night. */
    public function checkWeekly(): void
    {
        // An hour off: the nightly work does not begin at the same second.
        if ($this->updater->isAvailable() && $this->checkedAt() < now()->getTimestamp() - self::DAYS * 86400 + 3600 && $this->check()) {
            $this->tell();
        }
    }

    /** @return bool whether GitHub has answered */
    public function check(): bool
    {
        try {
            $response = Http::connectTimeout(5)->timeout(15)->withUserAgent('Straqe')->withOptions(['allow_redirects' => false])
                ->accept('application/vnd.github+json')->get(config()->string('cms.releases_url'));
            $release = $response->successful() ? $response->json() : null;
        } catch (Throwable) {
            return false;
        }

        if (! is_array($release)) {
            return false;
        }

        $version = ltrim(is_string($release['tag_name'] ?? null) ? $release['tag_name'] : '', 'v');
        $package = array_find((array) ($release['assets'] ?? []), fn (mixed $asset): bool => is_array($asset) && ($asset['name'] ?? null) === "straqe-{$version}.zip" && ($asset['state'] ?? null) === 'uploaded');
        $saved = ['checked_at' => now()->getTimestamp()] + $this->saved();

        // A release whose package is not there yet is none: next week it will be.
        if (preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $version) === 1 && is_array($package) && $this->isOurs($package['browser_download_url'] ?? null)) {
            $saved = [
                'version' => $version,
                'notes' => Str::limit(trim(str_replace(['**', '`'], '', is_string($release['body'] ?? null) ? $release['body'] : '')), 5000),
                'url' => $package['browser_download_url'],
                'size' => Value::int($package['size'] ?? 0),
            ] + $saved;
        }

        $this->settings->set([self::SETTING => $saved]);

        return true;
    }

    /**
     * The next part of the package, handed to the Updater.
     *
     * @return array{received: int, total: int}
     */
    public function fetch(int $offset): array
    {
        $release = $this->newer() ?? throw UpdateException::because('no_release');

        try {
            // GitHub sends on to its file store, with an address that is good for a few minutes.
            $address = Http::connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])->get($release['url'])->header('Location');

            if (preg_match('#^https://[a-z0-9.-]+\.githubusercontent\.com/#', $address) !== 1) {
                throw UpdateException::because('download');
            }

            $response = Http::connectTimeout(5)->timeout(28)->withOptions(['allow_redirects' => false])
                ->withHeaders(['Range' => 'bytes='.$offset.'-'.($offset + self::SLICE - 1)])->get($address);
            $part = $response->body();
        } catch (UpdateException $error) {
            throw $error;
        } catch (Throwable) {
            throw UpdateException::because('download');
        }

        // The whole file at once is fine too, if it is the first thing asked for.
        if ($part === '' || strlen($part) > $release['size'] - $offset || ($response->status() !== 206 && ($response->status() !== 200 || $offset !== 0))) {
            throw UpdateException::because('download');
        }

        return ['received' => $this->updater->receive($offset, $part), 'total' => $release['size']];
    }

    /** Once for each version, to everybody who can install it. */
    private function tell(): void
    {
        $release = $this->newer();
        $saved = $this->saved();

        if ($release === null || $saved['told'] === $release['version']) {
            return;
        }

        $this->settings->set([self::SETTING => ['told' => $release['version']] + $saved]);

        foreach (User::query()->with('role')->get()->filter(fn (User $user): bool => $user->isActive() && $user->hasCapability('system.update')) as $user) {
            Notification::route('mail', $user->email)->notify(new UpdateAvailable($release['version'], route('system.update'))->locale($this->languages->ofUser($user)));
        }
    }

    /** Of the owner, whatever the repository is called now; the signature decides about what is in it. */
    private function isOurs(mixed $url): bool
    {
        return is_string($url) && preg_match('#^https://github\.com/PixelDesigns/[A-Za-z0-9._-]+/releases/download/#', $url) === 1;
    }

    /** @return array{version: string, notes: string, url: string, size: int, checked_at: int, told: string} */
    private function saved(): array
    {
        $saved = (array) $this->settings->get(self::SETTING);
        $text = fn (string $key): string => is_string($saved[$key] ?? null) ? $saved[$key] : '';
        $number = fn (string $key): int => is_int($saved[$key] ?? null) ? $saved[$key] : 0;

        return ['version' => $text('version') === '' ? '0.0.0' : $text('version'), 'notes' => $text('notes'), 'url' => $text('url'), 'size' => $number('size'), 'checked_at' => $number('checked_at'), 'told' => $text('told')];
    }
}
