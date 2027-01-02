<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Elements\ElementRegistry;
use App\Builder\Styles\StyleCompiler;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\PreviewableEmbed;
use App\Core\System\Value;
use Throwable;

/**
 * What the modules let the pages embed (a form), drawn by the module before
 * the page: both renderers only put it in place (RenderContext::$embeds,
 * D-085). An element whose module is off shows nothing.
 */
final readonly class EmbedMarkup
{
    public function __construct(private ElementRegistry $elements, private Embeds $embeds) {}

    /**
     * @param  list<array<string, mixed>>  $tree  every tree of the page, global sections included
     * @param  string  $path  the page's public address: a form is sent there
     * @param  string|null  $entryId  whose page it is
     * @return array<string, string> by "kind:id"
     */
    public function forTree(array $tree, string $path = '', ?string $entryId = null): array
    {
        $markup = [];
        $this->embeds->at($path, $entryId);

        foreach (StyleCompiler::flatten($tree) as $node) {
            $definition = $this->elements->find(Value::string($node['type'] ?? ''));
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            foreach ($definition === null ? [] : $definition->settings as $setting) {
                $id = $settings[$setting['key']] ?? $setting['default'] ?? null;
                $kind = (string) ($setting['source'] ?? '');

                if ($setting['type'] === 'embed' && is_string($id) && ! isset($markup["{$kind}:{$id}"])) {
                    $markup["{$kind}:{$id}"] = $this->embeds->render($kind, $id);
                }
            }
        }

        return $markup;
    }

    /**
     * Everything that can be picked, for the builder.
     *
     * @return array<string, list<array{id: string, name: string, html: string}>> by kind
     */
    public function all(): array
    {
        $all = [];

        foreach ($this->embeds->kinds() as $kind) {
            $source = $this->embeds->source($kind);

            if ($source === null) {
                continue;
            }

            foreach ($source->options() as $option) {
                // One that shows only on its own page (the cart) comes with sample data; a broken sample never stops the builder.
                try {
                    $html = $source instanceof PreviewableEmbed ? $source->preview($option['id']) : $source->render($option['id']);
                } catch (Throwable $error) {
                    report($error);
                    $html = '';
                }

                $all[$kind][] = [...$option, 'html' => $html];
            }

            $all[$kind] ??= [];
        }

        return $all;
    }
}
