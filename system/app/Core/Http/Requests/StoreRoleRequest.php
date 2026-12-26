<?php

declare(strict_types=1);

namespace App\Core\Http\Requests;

use App\Core\Access\CapabilityRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class StoreRoleRequest extends FormRequest
{
    /** @return array<string, list<string|In>> */
    public function rules(CapabilityRegistry $capabilities): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'capabilities' => ['present', 'array'],
            'capabilities.*' => ['string', 'distinct', Rule::in($capabilities->grantableKeys())],
            'requires_two_factor' => ['required', 'boolean'],
        ];
    }
}
