<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

final readonly class RenderContext
{
    /**
     * @param  array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>  $media  by id
     * @param  bool  $editor  marks every element with data-bid for the canvas
     * @param  array<string, string>  $classes  names of the global classes by id
     * @param  array<string, list<array<string, mixed>>>  $sections  trees of the global sections by entry id, and the entry's own under "@content"
     * @param  array<string, array{kind: string, value: string}>  $data  what a template shows of the entry (DynamicData)
     * @param  array<string, array{items: list<array<string, array{kind: string, value: string}>>, empty: bool, links: list<array{label: string, url: string, current: bool}>, label: string, more?: string}>  $queries  the results of the list elements by element id (QueryRunner)
     * @param  array<string, string>  $menus  the lists of the menus by menu id (MenuMarkup)
     * @param  array<string, string>  $embeds  what the modules draw, by "kind:id" (EmbedMarkup)
     * @param  string  $prefix  the language prefix of the public addresses ("/en"), '' for the default language
     * @param  string  $languages  the language switcher's list, drawn by the server (LanguageMarkup)
     * @param  string  $social  the social icons' list, drawn by the server (SocialMarkup)
     * @param  array{url: string, title: string}  $share  the page shared by the share element, both URL-encoded
     * @param  string  $locale  the language drawn, for the language conditions ('' checks none)
     * @param  string  $now  the site time "YYYY-MM-DDTHH:MM", for the date conditions ('' checks none)
     * @param  string  $breadcrumbs  the items of the breadcrumbs element after the home page (BreadcrumbMarkup)
     * @param  array<string, list<string>>  $sets  the pictures of the galleries that show a folder, by BuilderMedia::setKey()
     * @param  array{level: string, layout: string}  $slide  while the slides of a content slides element are drawn: what they share
     * @param  ShownPage  $page  the page itself: which entry, how long, on which site
     */
    public function __construct(
        public array $media = [],
        public bool $editor = false,
        public array $classes = [],
        public array $sections = [],
        public array $data = [],
        public array $queries = [],
        public array $menus = [],
        public array $embeds = [],
        public string $prefix = '',
        public string $languages = '',
        public string $social = '',
        public array $share = ['url' => '', 'title' => ''],
        public string $locale = '',
        public string $now = '',
        public string $breadcrumbs = '',
        public array $sets = [],
        public array $slide = ['level' => 'h3', 'layout' => ''],
        public ShownPage $page = new ShownPage,
    ) {}

    /** Inside a global section nothing is selectable on its own. */
    public function embedded(): self
    {
        return new self($this->media, false, $this->classes, $this->sections, $this->data, $this->queries, $this->menus, $this->embeds, $this->prefix, $this->languages, $this->social, $this->share, $this->locale, $this->now, $this->breadcrumbs, $this->sets, $this->slide, $this->page);
    }

    /**
     * For one entry of a list: its data instead of the page's.
     *
     * @param  array<string, array{kind: string, value: string}>  $data
     */
    public function withData(array $data): self
    {
        return new self($this->media, $this->editor, $this->classes, $this->sections, $data, $this->queries, $this->menus, $this->embeds, $this->prefix, $this->languages, $this->social, $this->share, $this->locale, $this->now, $this->breadcrumbs, $this->sets, $this->slide, $this->page);
    }

    /** For the slides of one content slides element. */
    public function withSlide(string $level, string $layout): self
    {
        return new self($this->media, $this->editor, $this->classes, $this->sections, $this->data, $this->queries, $this->menus, $this->embeds, $this->prefix, $this->languages, $this->social, $this->share, $this->locale, $this->now, $this->breadcrumbs, $this->sets, ['level' => $level, 'layout' => $layout], $this->page);
    }

    public function withPage(ShownPage $page): self
    {
        return new self($this->media, $this->editor, $this->classes, $this->sections, $this->data, $this->queries, $this->menus, $this->embeds, $this->prefix, $this->languages, $this->social, $this->share, $this->locale, $this->now, $this->breadcrumbs, $this->sets, $this->slide, $page);
    }
}
