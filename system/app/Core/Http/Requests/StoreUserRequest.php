<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Concerns\ProfileValidationRules;
use App\Core\Language\AdminLanguage;
use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Settings\Settings;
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
        $own = $this->user()?->access_until;

        return [
            ...$this->profileRules($target instanceof User ? $target->id : null),
            'role_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $role = Role::query()->find($value);

                if (! $role instanceof Role || ! $this->user()?->can('assign', $role)) {
                    $fail(__('core.role_not_assignable'));
                }
            }],
            // The last day (D-181). A developer has none: somebody has to stay.
            'access_until' => [$own === null || ($target instanceof User && $target->access_until === null) ? 'nullable' : 'required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail) use ($target, $own): void {
                $today = now(app(Settings::class)->string('site.timezone'))->toDateString();

                // One that has passed may stay as it is while something else is changed.
                if ($value < $today && ! ($target instanceof User && $target->access_until === $value)) {
                    $fail(__('core.end_has_passed'));
                }

                // Nobody lets others in for longer than they have themselves.
                if ($own !== null && $value > $own && ! ($target instanceof User && $target->access_until === $value)) {
                    $fail(__('core.end_beyond_own', ['day' => $own]));
                }

                Role::query()->find($this->integer('role_id'))?->isDeveloper() === true && $fail(__('core.developer_without_end'));
            }],
            // Of the invitation, too.
            'language' => ['nullable', Rule::in(array_keys(AdminLanguage::ALL))],
        ];
    }

    public function language(): ?string
    {
        return $this->string('language')->toString() ?: null;
    }

    public function until(): ?string
    {
        return $this->string('access_until')->toString() ?: null;
    }

    public function role(): Role
    {
        return Role::query()->findOrFail($this->integer('role_id'));
    }
}
