<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Concerns\ProfileValidationRules;
use App\Core\Language\AdminLanguage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user() ?? abort(401);

        return [
            ...$this->profileRules($user->id),
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'language' => ['sometimes', 'required', Rule::in(array_keys(AdminLanguage::ALL))],
            // Public: the author box shows it under the entries.
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            // The address opens the account (a new password goes there): an open screen is not enough to change it.
            'current_password' => $this->input('email') === $user->email ? ['nullable'] : ['required', 'string', 'current_password'],
        ];
    }
}
