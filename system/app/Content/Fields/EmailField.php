<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;

class EmailField extends TextField
{
    public function name(): string
    {
        return 'email';
    }

    public function options(): array
    {
        return [];
    }

    protected function valueRules(FieldDefinition $field): array
    {
        return ['string', 'email', 'max:255'];
    }
}
