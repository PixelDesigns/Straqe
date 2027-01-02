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
     * @param  array<string, mixed>  $up  what is set on the element whose items are being drawn (an accordion), and its id
     * @param  array<string, string>  $drawings  the lines of the uploaded icons that draw themselves, by file id (SvgLines)
     * @param  array<string, string>  $types  the names of the content types a search can be about, by key (PublicTypes)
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
        public array $drawings = [],
        public array $up = [],
        public array $types = [],
    ) {}

    /** Inside a global section nothing is selectable on its own. */
    public function embedded(): self
    {
        return $this->with(editor: false);
    }

    /**
     * For one entry of a list: its data instead of the page's.
     *
     * @param  array<string, array{kind: string, value: string}>  $data
     */
    public function withData(array $data): self
    {
        return $this->with(data: $data);
    }

    /** For the slides of one content slides element. */
    public function withSlide(string $level, string $layout): self
    {
        return $this->with(slide: ['level' => $level, 'layout' => $layout]);
    }

    /**
     * For the items of one element.
     *
     * @param  array<string, mixed>  $up
     */
    public function withUp(array $up): self
    {
        return $this->with(up: $up);
    }

    public function withPage(ShownPage $page): self
    {
        return $this->with(page: $page);
    }

    /**
     * @param  array<string, array{kind: string, value: string}>|null  $data
     * @param  array{level: string, layout: string}|null  $slide
     * @param  array<string, mixed>|null  $up
     */
    private function with(?bool $editor = null, ?array $data = null, ?array $slide = null, ?array $up = null, ?ShownPage $page = null): self
    {
        return new self(
            media: $this->media,
            editor: $editor ?? $this->editor,
            classes: $this->classes,
            sections: $this->sections,
            data: $data ?? $this->data,
            queries: $this->queries,
            menus: $this->menus,
            embeds: $this->embeds,
            prefix: $this->prefix,
            languages: $this->languages,
            social: $this->social,
            share: $this->share,
            locale: $this->locale,
            now: $this->now,
            breadcrumbs: $this->breadcrumbs,
            sets: $this->sets,
            slide: $slide ?? $this->slide,
            page: $page ?? $this->page,
            drawings: $this->drawings,
            up: $up ?? $this->up,
            types: $this->types,
        );
    }
}
