<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use Illuminate\Contracts\Container\Container;
use LogicException;

/** The known field types by name. */
final class FieldTypes
{
    private const array CLASSES = [
        TextField::class, TextareaField::class, RichtextField::class, NumberField::class, ToggleField::class,
        SelectField::class, DateField::class, DatetimeField::class, TimeField::class, EmailField::class, UrlField::class,
        LinkField::class, ColorField::class, MediaField::class, RelationField::class, TermsField::class,
        GroupField::class, RepeaterField::class, ContentTypesField::class,
    ];

    /** @var array<string, FieldType> */
    private array $types = [];

    public function __construct(Container $container)
    {
        foreach (self::CLASSES as $class) {
            $type = $container->make($class);
            $this->types[$type->name()] = $type;
        }
    }

    public function find(string $name): ?FieldType
    {
        return $this->types[$name] ?? null;
    }

    public function of(FieldDefinition $field): FieldType
    {
        return $this->types[$field->type] ?? throw new LogicException("Unknown field type [{$field->type}].");
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->types);
    }
}
