<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SecuritySettingsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'session_lifetime' => ['required', 'integer', 'between:15,10080'],
            'log_retention_days' => ['required', 'integer', 'between:30,3650'],
        ];
    }
}
