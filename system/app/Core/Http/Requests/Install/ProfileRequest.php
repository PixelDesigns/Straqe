<?php

declare(strict_types=1);

namespace App\Core\Http\Requests\Install;

use App\Core\Users\Avatars;
use Illuminate\Foundation\Http\FormRequest;

class ProfileRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            ...Avatars::rules(),
        ];
    }
}
