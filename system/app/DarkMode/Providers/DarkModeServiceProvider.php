<?php

declare(strict_types=1);

namespace App\DarkMode\Providers;

use App\Core\Privacy\Disclosures;
use Illuminate\Support\ServiceProvider;

/**
 * The Dark mode module (D-174): the pages in a dark look too, by the
 * visitor's device or choice. The colors are made by the builder
 * (Builder\Dark) and set on the Design page. Switched off, every page is
 * light and the switch shows nowhere, but what was set stays.
 */
class DarkModeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(Disclosures::class, fn (Disclosures $disclosures) => $disclosures->add(fn (): array => [Disclosures::item('storage', 'theme', 'cms-theme')]));
    }
}
