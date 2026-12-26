<?php

declare(strict_types=1);

namespace App\Core\Http\Requests\Install;

use App\Core\Settings\SiteOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\NotIn;

class SiteRequest extends FormRequest
{
    /** Paths that are used by something else. */
    private const array RESERVED_PATHS = ['api', 'assets', 'cache', 'cgi-bin', 'index', 'install', 'media', 'public', 'site', 'storage', 'system', 'up'];

    /** @return array<string, list<string|In|NotIn>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'locale' => ['required', Rule::in(array_keys(SiteOptions::locales()))],
            'timezone' => ['required', Rule::in(SiteOptions::timezones())],
            'admin_path' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(self::RESERVED_PATHS)],
        ];
    }
}
