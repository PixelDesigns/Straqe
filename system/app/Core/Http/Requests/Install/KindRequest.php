<?php

declare(strict_types=1);

namespace App\Core\Http\Requests\Install;

use App\Core\Install\SiteKinds;
use App\Core\Modules\Modules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class KindRequest extends FormRequest
{
    /** @return array<string, list<string|In>> */
    public function rules(Modules $modules): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(SiteKinds::keys())],
            'modules' => ['present', 'array', 'list'],
            'modules.*' => ['string', Rule::in(array_keys($modules->all()))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['kind.required' => (string) __('install.kind_required')];
    }
}
