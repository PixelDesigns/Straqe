<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Concerns\PasswordValidationRules;
use App\Core\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AcceptInvitationRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['name' => $this->nameRules(), 'password' => $this->passwordRules()];
    }
}
