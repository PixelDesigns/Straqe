<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Settings\SiteOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class GeneralSettingsRequest extends FormRequest
{
    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'locale' => ['required', Rule::in(array_keys(SiteOptions::locales()))],
            'timezone' => ['required', Rule::in(SiteOptions::timezones())],
            'date_format' => ['required', Rule::in(SiteOptions::DATE_FORMATS)],
            // An image of the media library: only from this site, so the admin loads nothing from elsewhere.
            'icon' => ['nullable', 'string', 'max:1000', 'regex:~^/(?!/)[^\s"<>]*$~'],
        ];
    }
}
