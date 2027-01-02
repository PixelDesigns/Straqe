<?php

declare(strict_types=1);

namespace App\Core\Http\Middleware;

use App\Core\Mail\MailBrand;
use App\Core\Models\User;
use App\Core\Navigation\Navigation;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Core\Users\Avatars;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version. The language is part of it: the texts
     * are loaded with the page, so another one (signing in, the profile) reloads it.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return @md5_file(public_path('assets/admin/manifest.json')).'-'.app()->getLocale();
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // For the warning before the session runs out (SessionGuard.vue).
            'sessionMinutes' => $user instanceof User ? Value::int(config('session.lifetime')) : 0,
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->name,
                    'avatar' => app(Avatars::class)->shown($user),
                ] : null,
            ],
            // Only worked out when a page is drawn: not for autosaves, locks and polls.
            'navigation' => fn (): array => $user instanceof User ? app(Navigation::class)->for($user) : [],
            'formats' => fn (): array => [
                'timezone' => app(Settings::class)->string('site.timezone'),
                'date' => app(Settings::class)->string('site.date_format'),
            ],
            // The sign-in pages in the site's look (M11.5): the logo and colour of the e-mails.
            'brand' => $user instanceof User ? null : fn (): array => [
                'name' => app(MailBrand::class)->name(),
                'logo' => app(MailBrand::class)->logo(),
                // Only a colour that was set: otherwise the admin's own stays.
                'color' => app(MailBrand::class)->color() !== MailBrand::DEFAULT_COLOR ? app(MailBrand::class)->color() : null,
                'text' => app(MailBrand::class)->textColor(),
            ],
            'adminIcon' => $user instanceof User ? fn (): string => app(Settings::class)->string('admin.icon') : '',
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
