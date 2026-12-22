<?php

declare(strict_types=1);

namespace App\Core\System;

use JsonSerializable;

final readonly class Check implements JsonSerializable
{
    public function __construct(
        public string $key,
        public CheckStatus $status,
        public string $value,
        public ?string $hint = null,
    ) {}

    /** @return array{key: string, label: string, status: string, value: string, hint: string|null} */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key,
            'label' => __("system.checks.{$this->key}"),
            'status' => $this->status->value,
            'value' => $this->value,
            'hint' => $this->status === CheckStatus::Ok ? null : $this->hint,
        ];
    }
}
