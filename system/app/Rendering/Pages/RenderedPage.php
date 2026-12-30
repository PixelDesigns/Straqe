<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

/** The parts of a page for the layout: header, content, footer and their CSS. */
final readonly class RenderedPage
{
    public function __construct(
        public string $header = '',
        public string $main = '',
        public string $footer = '',
        /** CSS in the order of D-060: element types, the design system (a shared file), the page's elements. */
        public string $defaultsCss = '',
        public string $designCss = '',
        public string $pageCss = '',
        /** @var list<array<string, mixed>> schema.org from the elements (FaqSchema) */
        public array $schema = [],
        /** @var list<array<string, string>> attributes of the preload links (PageMedia) */
        public array $preloads = [],
        public PageExtras $extras = new PageExtras,
    ) {}

    public function withoutScripts(): self
    {
        return new self($this->header, $this->main, $this->footer, $this->defaultsCss, $this->designCss, $this->pageCss, $this->schema, $this->preloads, $this->extras->withoutScripts());
    }
}
