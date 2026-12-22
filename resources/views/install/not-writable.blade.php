<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('install.not_writable_title') }}</title>
        <style>
            :root { color-scheme: light dark; }
            body { margin: 0; min-height: 100vh; display: grid; place-content: center; padding: 1.5rem; font-family: system-ui, sans-serif; text-align: center; }
            h1 { margin: 0 0 .5rem; font-size: 1.75rem; }
            p { margin: 0 auto; max-width: 32rem; }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ __('install.not_writable_title') }}</h1>
            <p>{{ __('install.not_writable_text') }}</p>
        </main>
    </body>
</html>
