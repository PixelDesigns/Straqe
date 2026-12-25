<!DOCTYPE html>
<html lang="{{ $lang }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($tracking)
            @include('rendering.partials.tracking-head')
        @endif
        <title>{{ $head->title }}</title>
        @foreach ($page->preloads as $link)
            <link rel="preload"@foreach ($link as $name => $value) {{ $name }}="{{ $value }}"@endforeach>
        @endforeach
        @if ($head->description !== '')
            <meta name="description" content="{{ $head->description }}">
        @endif
        @if ($noindex)
            <meta name="robots" content="noindex">
        @endif
        @if ($head->canonical)
            <link rel="canonical" href="{{ $head->canonical }}">
        @endif
        @foreach ($head->alternates as $alternate)
            <link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['url'] }}">
        @endforeach
        <link rel="icon" href="{{ $icon['url'] }}">
        @if ($icon['png'])
            <link rel="apple-touch-icon" href="{{ $icon['url'] }}">
        @endif
        <meta property="og:type" content="{{ $head->type }}">
        <meta property="og:title" content="{{ $head->title }}">
        @if ($head->description !== '')
            <meta property="og:description" content="{{ $head->description }}">
        @endif
        @if ($head->canonical)
            <meta property="og:url" content="{{ $head->canonical }}">
        @endif
        @if ($head->siteName !== '')
            <meta property="og:site_name" content="{{ $head->siteName }}">
        @endif
        <meta property="og:locale" content="{{ $head->locale }}">
        @if ($head->image)
            <meta property="og:image" content="{{ $head->image['url'] }}">
            @if ($head->image['width'])
                <meta property="og:image:width" content="{{ $head->image['width'] }}">
                <meta property="og:image:height" content="{{ $head->image['height'] }}">
            @endif
            @if ($head->image['alt'] !== '')
                <meta property="og:image:alt" content="{{ $head->image['alt'] }}">
            @endif
        @endif
        <meta name="twitter:card" content="{{ $head->image ? 'summary_large_image' : 'summary' }}">
        @if ($head->feed)
            <link rel="alternate" type="application/rss+xml" title="{{ $head->siteName }}" href="{{ $head->feed }}">
        @endif
        @if ($head->schema !== [])
            <script type="application/ld+json">{!! $head->schemaJson() !!}</script>
        @endif
        @if ($page->schema !== [])
            {{-- What the elements tell search engines (the FAQ of an accordion). --}}
            <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $page->schema], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endif
        <style>{!! $baseCss !!}
.cms-default{max-width:46rem;margin:0 auto;padding:3rem 1.5rem}.cms-default h1{margin:0 0 .5rem;font-size:clamp(1.75rem,4vw,2.5rem);line-height:1.2}.cms-default .cms-meta{margin:0 0 2rem;color:#666;font-size:.9rem}.cms-default section{margin:0 0 1.5rem}.cms-default h2{margin:0 0 .25rem;font-size:.8rem;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#666}.cms-default figure{margin:0 0 1rem}.cms-default img{height:auto;border-radius:.375rem}.cms-list article{padding:1.25rem 0;border-top:1px solid #eee}.cms-list h2{margin:0 0 .25rem;font-size:1.25rem;font-weight:600;letter-spacing:0;text-transform:none;color:inherit}.cms-list h2 a{color:inherit}.cms-list article p{margin:0 0 .25rem}.cms-search{display:flex;gap:.5rem;margin:0 0 1.5rem}.cms-search input{flex:1;min-width:0;padding:.625rem .75rem;border:1px solid #8c8c8c;border-radius:.375rem;font:inherit}.cms-search input::placeholder{color:#6b6b6b;opacity:1}.cms-search button{padding:.625rem 1rem;border:0;border-radius:.375rem;background:#1f1f1f;color:#fff;font:inherit}.cms-pagination{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1.5rem}.cms-pagination a,.cms-pagination span{display:inline-flex;min-width:2.25rem;justify-content:center;padding:.375rem .625rem;border:1px solid #ddd;border-radius:.375rem;color:inherit;text-decoration:none}.cms-pagination span{background:#1f1f1f;border-color:#1f1f1f;color:#fff}
.cms-skip{position:absolute;left:-999rem;z-index:2147483645;padding:.75rem 1.25rem;border-radius:.375rem;background:#1f1f1f;color:#fff}.cms-skip:focus{left:1rem;top:1rem}main:focus{outline:0}
.cms-header{position:sticky;top:0;z-index:100;transition:transform .3s}.cms-header.is-away{transform:translateY(-100%)}@media (prefers-reduced-motion:reduce){.cms-header{transition:none}}
@if ($preview).cms-preview{position:sticky;top:0;z-index:2147483647;padding:.5rem 1rem;background:#116dff;color:#fff;font:500 .875rem/1.4 system-ui,sans-serif;text-align:center}@endif
{!! $page->defaultsCss !!}</style>
        @if (str_contains($page->header.$page->main.$page->footer, 'data-cms-animate'))
            {{-- Scroll animations (M12.4): only with the script are the elements hidden before they come in. --}}
            <script>document.documentElement.classList.add('cms-anim')</script>
        @endif
        @if ($designUrl)
            <link rel="stylesheet" href="{{ $designUrl }}">
        @endif
        @if ($designCss !== '')
            <style>{!! $designCss !!}</style>
        @endif
        @if ($page->pageCss !== '')
            <style>{!! $page->pageCss !!}</style>
        @endif
    </head>
    <body>
        <a class="cms-skip" href="#cms-main">{{ __('public.skip_to_content') }}</a>
        @if ($preview)
            <div class="cms-preview">{{ __('public.preview_bar') }}</div>
        @endif
        {!! $page->header !!}
        <main id="cms-main" tabindex="-1">{!! $page->main !!}</main>
        {!! $page->footer !!}
        @if ($tracking)
            @include('rendering.partials.tracking-body')
        @endif
        @if ($measure)
            @include('rendering.partials.measure-frame')
        @endif
        @include('rendering.partials.element-scripts')
        @if ($prefetch !== null)
            <script type="speculationrules">{!! $prefetch !!}</script>
        @endif
    </body>
</html>
