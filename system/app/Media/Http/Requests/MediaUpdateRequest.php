<?php

declare(strict_types=1);

namespace App\Media\Http\Requests;

use App\Core\System\Value;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Access is checked by the "can" middleware of the route. */
class MediaUpdateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'alt' => ['sometimes', 'nullable', 'string', 'max:500'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'focal' => ['sometimes', 'nullable', 'array', 'size:2'],
            'focal.*' => ['numeric', 'between:0,1'],
            'folder_id' => ['sometimes', 'nullable', 'ulid', Rule::exists('media_folders', 'id')],
        ];
    }

    /** @return array{alt?: string|null, title?: string|null, caption?: string|null, focal?: array{float, float}|null, folder_id?: string|null} */
    public function changes(): array
    {
        $changes = [];

        foreach (['alt', 'title', 'caption', 'folder_id'] as $key) {
            if ($this->has($key)) {
                $value = $this->input($key);
                $changes[$key] = is_string($value) ? $value : null;
            }
        }

        if ($this->has('focal')) {
            $focal = $this->input('focal');
            $changes['focal'] = is_array($focal) ? [round(Value::float($focal[0]), 4), round(Value::float($focal[1]), 4)] : null;
        }

        /** @var array{alt?: string|null, title?: string|null, caption?: string|null, focal?: array{float, float}|null, folder_id?: string|null} */
        return $changes;
    }
}
