<?php

declare(strict_types=1);

namespace App\Content\Conditions;

use App\Core\Access\SignedIn;
use App\Core\Http\Countries;
use App\Core\Http\UserAgent;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Http\Request;

/**
 * What the display conditions may ask about whoever reads the page (D-166).
 * Each is worked out only when a condition asks for it, and kept nowhere:
 * the session, the address and the browser of a visitor are read, not stored.
 */
final class Visitor
{
    /** The cookie in which an iPad says that it is no Mac. */
    public const string TABLET_COOKIE = 'cms_tablet';

    private ?UserAgent $agent = null;

    private ?string $country = null;

    /** @var array{User|null, list<string>}|null */
    private ?array $signedIn = null;

    public function __construct(private readonly ?Request $request) {}

    /** Somebody nothing is known about: for what is drawn for no one in particular (the public API). */
    public static function nobody(): self
    {
        return new self(null);
    }

    /** What was asked, for a module that knows its own visitors; an empty one for nobody. */
    public function request(): Request
    {
        return $this->request ?? new Request;
    }

    public function agent(): UserAgent
    {
        return $this->agent ??= new UserAgent((string) $this->request?->userAgent(), $this->request?->cookies->get(self::TABLET_COOKIE) === '1');
    }

    /** "HU", or '' where it is not known. */
    public function country(): string
    {
        return $this->country ??= $this->request === null ? '' : app(Countries::class)->ofRequest($this->request);
    }

    public function user(): ?User
    {
        return $this->signedIn()[0];
    }

    /** @return list<string> the accounts of the modules they are signed in with ("customer") */
    public function accounts(): array
    {
        return $this->signedIn()[1];
    }

    public function isSignedIn(): bool
    {
        return $this->user() !== null || $this->accounts() !== [];
    }

    /** What the visitor answered to the cookie banner: null before they did. */
    public function consentedTo(string $category): ?bool
    {
        $cookie = $this->request?->cookies->get('cms_consent');
        $choice = is_string($cookie) ? json_decode($cookie, true) : null;

        // A new version of the banner asks everybody again.
        if (! is_array($choice) || ($choice['v'] ?? null) !== max(1, app(Settings::class)->integer('consent.version'))) {
            return null;
        }

        return (bool) ($choice[$category === 'statistics' ? 's' : 'm'] ?? false);
    }

    /** @return array{User|null, list<string>} */
    private function signedIn(): array
    {
        return $this->signedIn ??= $this->request === null ? [null, []] : [app(SignedIn::class)->user($this->request), app(SignedIn::class)->accounts($this->request)];
    }
}
