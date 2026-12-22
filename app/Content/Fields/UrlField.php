<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class UrlField extends TextField
{
    public function name(): string
    {
        return 'url';
    }

    public function options(): array
    {
        return [];
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['string', 'url:http,https', 'max:2000'];
    }
}
