<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Concerns\ProfileValidationRules;
use App\Core\Language\AdminLanguage;
use App\Core\Models\Role;
use App\Core\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** For inviting and editing: both need an assignable role. */
class StoreUserRequest extends FormRequest
{
    use ProfileValidationRules;

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower($this->string('email')->toString())]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $target = $this->route('user');

        return [
            ...$this->profileRules($target instanceof User ? $target->id : null),
            'role_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $role = Role::query()->find($value);

                if (! $role instanceof Role || ! $this->user()?->can('assign', $role)) {
                    $fail(__('core.role_not_assignable'));
                }
            }],
            // Of the invitation, too.
            'language' => ['nullable', Rule::in(array_keys(AdminLanguage::ALL))],
        ];
    }

    public function language(): ?string
    {
        return $this->string('language')->toString() ?: null;
    }

    public function role(): Role
    {
        return Role::query()->findOrFail($this->integer('role_id'));
    }
}
