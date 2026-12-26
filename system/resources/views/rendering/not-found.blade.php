<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('public.not_found_title') }}</title>
        <style>{!! $baseCss !!}main{min-height:100vh;display:grid;place-content:center;padding:1.5rem;text-align:center}h1{margin:0 0 .5rem;font-size:1.75rem}p{margin:0 0 1rem}</style>
        @include('rendering.partials.tracking-head')
    </head>
    <body>
        <main>
            <h1>{{ __('public.not_found_title') }}</h1>
            <p>{{ __('public.not_found_text') }}</p>
            <p><a href="{{ app(\App\Content\PublicUrls::class)->to('/') }}">{{ __('public.back_home') }}</a></p>
        </main>
        @include('rendering.partials.tracking-body')
    </body>
</html>
