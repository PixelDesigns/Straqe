<?php

declare(strict_types=1);

namespace App\Core\Users;

use App\Core\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Config;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * The picture of a user (D-161), one short text in their row:
 *
 *   art:{key}     a drawing of the system, public/assets/avatars/{key}.svg
 *   mono:{colour} their initials on a colour (resources/js/lib/avatar.ts)
 *   photo:{file}  their own photo, in storage, never in the web root
 *   null          their initials, plain
 */
final readonly class Avatars
{
    public const string FOLDER = 'avatars';

    public const array ART = ['nova', 'pixel', 'bloom', 'orbit', 'fjord', 'ember', 'fern', 'luna', 'wave', 'prism', 'dawn', 'mosaic', 'mira', 'odin', 'vera', 'otto', 'sena', 'iris'];

    public const array COLOURS = ['ink', 'blue', 'green', 'coral', 'amber', 'pink', 'teal', 'plum'];

    /** The browser sends a square it has already cut out (AvatarPicker.vue). */
    public const int MAX_SENT = 1024;

    private const int SIZE = 256;

    /** For the public author box, inside the page itself. */
    private const int SMALL = 128;

    /** @return array<string, list<mixed>> of the form that sends one */
    public static function rules(): array
    {
        $side = self::MAX_SENT;

        return [
            'avatar' => ['nullable', 'string', 'in:photo,'.implode(',', self::choices())],
            'photo' => ['nullable', 'required_if:avatar,photo', 'file', 'max:4096', 'mimetypes:image/jpeg,image/png,image/webp', "dimensions:max_width={$side},max_height={$side}"],
        ];
    }

    /** @return list<string> */
    public static function choices(): array
    {
        return [
            ...array_map(fn (string $key): string => "art:{$key}", self::ART),
            ...array_map(fn (string $key): string => "mono:{$key}", self::COLOURS),
        ];
    }

    /** What was chosen on the form as it goes into the row; a photo is drawn anew, so nothing else that was in the file is kept. */
    public function fromForm(?string $choice, ?UploadedFile $photo): ?string
    {
        if ($choice !== 'photo') {
            return in_array($choice, self::choices(), true) ? $choice : null;
        }

        if ($photo === null) {
            throw ValidationException::withMessages(['photo' => __('core.avatar_unreadable')]);
        }

        try {
            $manager = $this->manager();
            $webp = $manager->driver->supports('webp');
            $file = Str::lower((string) Str::ulid()).($webp ? '.webp' : '.jpg');
            $encoder = $webp ? new WebpEncoder(quality: 82, strip: true) : new JpegEncoder(quality: 85, strip: true);
            $image = $manager->decodePath($photo->getPathname());
            File::ensureDirectoryExists(self::folder(), 0755);

            foreach ([self::SIZE => $file, self::SMALL => self::small($file)] as $side => $name) {
                (clone $image)->cover($side, $side)->encode($encoder)->save(self::folder().'/'.$name);
            }
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['photo' => __('core.avatar_unreadable')]);
        }

        return "photo:{$file}";
    }

    /** Puts it on the user; the file of the photo before goes once the row is saved. */
    public function set(User $user, ?string $avatar): void
    {
        $before = $user->avatar;
        $user->avatar = $avatar;
        $user->save();

        if ($before !== $avatar) {
            $this->forget($before);
        }
    }

    public function forget(?string $avatar): void
    {
        $file = self::file($avatar);

        if ($file !== null) {
            DB::afterCommit(fn () => File::delete([self::folder().'/'.$file, self::folder().'/'.self::small($file)]));
        }
    }

    /** @return string|null the absolute path of the photo, if there is one */
    public function path(User $user, bool $small = false): ?string
    {
        $file = self::file($user->avatar);
        $path = $file === null ? null : self::folder().'/'.($small ? self::small($file) : $file);

        return $path !== null && is_file($path) ? $path : null;
    }

    /**
     * For the admin. The address of a photo carries its name, so a new one shows at once.
     *
     * @return array{image: string|null, colour: string|null}
     */
    public function shown(User $user): array
    {
        [$kind, $value] = explode(':', (string) $user->avatar, 2) + [1 => ''];

        return [
            'image' => match ($kind) {
                'art' => "/assets/avatars/{$value}.svg",
                'photo' => route('avatar.show', ['user' => $user->id, 'v' => substr($value, 0, 26)], absolute: false),
                default => null,
            },
            'colour' => $kind === 'mono' ? $value : null,
        ];
    }

    /**
     * The address of the picture for visitors: only if its owner said so. A
     * photo is written into the page, so it needs no public address, and it
     * is gone from the site with the page that showed it.
     */
    public function publicImage(User $user): ?string
    {
        if (! $user->avatar_public) {
            return null;
        }

        if (str_starts_with((string) $user->avatar, 'art:')) {
            return $this->shown($user)['image'];
        }

        $path = $this->path($user, small: true);

        return $path === null ? null : self::inline($path);
    }

    public static function inline(string $path): string
    {
        $type = str_ends_with($path, '.webp') ? 'webp' : 'jpeg';

        return "data:image/{$type};base64,".base64_encode((string) file_get_contents($path));
    }

    public static function folder(): string
    {
        return storage_path('app/private/'.self::FOLDER);
    }

    private static function file(?string $avatar): ?string
    {
        // Only a name this class has made: it becomes a path.
        return preg_match('/^photo:([0-9a-z]{26}\.(?:webp|jpg))$/', (string) $avatar, $match) === 1 ? $match[1] : null;
    }

    private static function small(string $file): string
    {
        return str_replace('.', '-s.', $file);
    }

    private function manager(): ImageManager
    {
        $config = new Config(autoOrientation: true, decodeAnimation: false, strip: true);

        return new ImageManager(extension_loaded('imagick') ? new ImagickDriver($config) : new GdDriver($config));
    }
}
