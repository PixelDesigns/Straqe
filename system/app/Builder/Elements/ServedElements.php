<?php

declare(strict_types=1);

namespace App\Builder\Elements;

use App\Content\Embeds\Embeds;
use App\Core\Modules\Modules;

/** Which elements draw something on this site: those of a module switched off do not. */
final readonly class ServedElements
{
    /** The groups of elements that belong to the module of the same name. */
    private const array MODULES = ['shop', 'events', 'booking', 'documents'];

    public function __construct(private ElementRegistry $elements, private Modules $modules, private Embeds $embeds) {}

    /** @return list<string> the types of the elements nothing would draw */
    public function missing(): array
    {
        return array_keys(array_filter($this->elements->all(), fn (ElementDefinition $element): bool => ! $this->isServed($element)));
    }

    private function isServed(ElementDefinition $element): bool
    {
        if (in_array($element->group, self::MODULES, true) && ! $this->modules->isEnabled($element->group)) {
            return false;
        }

        return ! array_any($element->settings, fn (array $setting): bool => $setting['type'] === 'embed' && $this->embeds->source($setting['source'] ?? '') === null);
    }
}
