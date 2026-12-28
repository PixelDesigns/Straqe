<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="app-name" content="{{ config('app.name') }}">
        <meta name="admin-path" content="{{ config('cms.admin_path') }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: #f7f7f7;
            }

            html.dark {
                background-color: #141414;
            }
        </style>

        @php($adminIcon = app(\App\Core\Settings\Settings::class)->string('admin.icon'))
        @if ($adminIcon !== '')
            <link rel="icon" href="{{ $adminIcon }}">
        @else
            {{-- With a mark of the file's content: a browser keeps a tab icon for long, a new one must show at once. --}}
            @php($iconVersion = substr((string) @md5_file(public_path('assets/favicon.svg')), 0, 8))
            <link rel="icon" href="/assets/favicon.svg?v={{ $iconVersion }}" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png?v={{ $iconVersion }}">
        @endif

        {{-- The system's own fonts: Straqe Text for the text, Straqe Sans for the headings. --}}
        <link rel="stylesheet" href="/assets/fonts/straqe.css?v={{ substr((string) @md5_file(public_path('assets/fonts/straqe.css')), 0, 8) }}">

        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        {{-- Only fetched here, not run: a page reads its texts as it starts, and app.ts loads those first. --}}
        @foreach (\App\Core\Http\PagePreloads::for($page['component'], app()->getLocale()) as $script)
            <link rel="modulepreload" href="{{ $script }}" nonce="{{ Vite::cspNonce() }}">
        @endforeach
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
