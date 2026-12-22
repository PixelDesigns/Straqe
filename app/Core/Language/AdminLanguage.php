<?php

declare(strict_types=1);

namespace App\Core\Language;

use App\Core\Models\User;
use App\Core\Settings\Settings;
use Illuminate\Http\Request;

/**
 * The language of the admin (D-127): everyone picks their own on the profile
 * page. It has nothing to do with the languages of the content, which are in
 * Content\Locales. A new language is a line here and a folder in resources/lang.
 */
final readonly class AdminLanguage
{
    /** Each in its own words. */
    public const array ALL = ['hu' => 'Magyar', 'en' => 'English'];

    /** The visitors' texts of the system (public.php and the like) are there in these. */
    private const array PUBLIC = ['hu', 'en', 'de'];

    /** Remembers the last user's language for the sign-in page. */
    public const string COOKIE = 'admin_language';

    public function __construct(private Settings $settings) {}

    /** @phpstan-assert-if-true key-of<self::ALL> $language */
    public static function has(mixed $language): bool
    {
        return is_string($language) && isset(self::ALL[$language]);
    }

    /** Of the admin texts that belong to nobody in particular: the site's language, or English. */
    public function ofSite(): string
    {
        $locale = $this->settings->string('site.locale');

        return self::has($locale) ? $locale : 'en';
    }

    /** What the system speaks outside the admin until a page says otherwise. */
    public function ofVisitors(): string
    {
        $locale = $this->settings->string('site.locale');

        return in_array($locale, self::PUBLIC, true) ? $locale : 'en';
    }

    public function ofUser(User $user): string
    {
        return self::has($user->locale) ? $user->locale : $this->ofSite();
    }

    /** For a letter to an address typed into a setting: that of the account behind it, if there is one. */
    public function ofAddress(string $email): string
    {
        $user = User::query()->where('email', $email)->first();

        return $user === null ? $this->ofSite() : $this->ofUser($user);
    }

    /** The first one the browser asks for that the admin speaks; the installer has nothing else to go by. */
    public static function ofBrowser(Request $request): string
    {
        foreach ($request->getLanguages() as $language) {
            $code = strtolower(substr($language, 0, 2));

            if (self::has($code)) {
                return $code;
            }
        }

        return 'en';
    }
}
