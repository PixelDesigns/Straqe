<?php

declare(strict_types=1);

namespace App\Content\Fields;

class TextareaField extends TextField
{
    protected const int MAX = 20000;

    public function name(): string
    {
        return 'textarea';
    }

    public function isIndexable(): bool
    {
        return false;
    }
}
