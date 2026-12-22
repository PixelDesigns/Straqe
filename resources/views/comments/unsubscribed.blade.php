<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('comments.unsubscribed.title') }}</title>
        <style>body{max-width:32rem;margin:4rem auto;padding:0 1.5rem;font:16px/1.5 system-ui,sans-serif;color:#1f1f1f}</style>
    </head>
    <body>
        <h1>{{ __('comments.unsubscribed.title') }}</h1>
        <p>{{ $done ? __('comments.unsubscribed.text') : __('comments.unsubscribed.unknown') }}</p>
        <p><a href="{{ url('/') }}">{{ __('comments.unsubscribed.home') }}</a></p>
    </body>
</html>
