<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\EnvironmentFactory;
use Keepsuit\Liquid\Render\ResourceLimits;
use Keepsuit\Liquid\Template;

final class LiquidRenderer implements TemplateRenderer
{
    private ?Environment $environment = null;

    /** @var array<string, Template> parsed templates by their text */
    private array $parsed = [];

    public function render(string $template, array $data): string
    {
        $environment = $this->environment();
        $parsed = $this->parsed[$template] ??= $environment->parseString($template);

        return $parsed->render($environment->newRenderContext(data: $data));
    }

    public function problem(string $template): ?string
    {
        try {
            $this->parsed[$template] ??= $this->environment()->parseString($template);

            return null;
        } catch (\Throwable $error) {
            return $error->getMessage();
        }
    }

    private function environment(): Environment
    {
        return $this->environment ??= EnvironmentFactory::new()
            ->setRethrowErrors(true)
            // A template may not run away with memory or time (spec 3.3).
            ->setResourceLimits(new ResourceLimits(renderLengthLimit: 5_000_000, renderScoreLimit: 500_000))
            ->build();
    }
}
