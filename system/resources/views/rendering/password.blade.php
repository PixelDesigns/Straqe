<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $entry->title }}</title>
        <style>{!! $baseCss !!}main{min-height:100vh;display:grid;place-content:center;padding:1.5rem}form{display:grid;gap:.75rem;width:min(22rem,100%)}h1{margin:0;font-size:1.5rem}p{margin:0}input,button{font:inherit;padding:.625rem .75rem;border-radius:.375rem}input{border:1px solid #8c8c8c}button{border:0;background:#1f1f1f;color:#fff;cursor:pointer}.error{color:#b42318}</style>
        @include('rendering.partials.tracking-head')
    </head>
    <body>
        <main>
            <form method="post">
                <h1>{{ $entry->title }}</h1>
                <p>{{ __('public.password_help') }}</p>
                @if ($error)
                    <p class="error" role="alert">{{ $error }}</p>
                @endif
                <label for="password">{{ __('public.password_label') }}</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="current-password">
                <button type="submit">{{ __('public.password_submit') }}</button>
            </form>
        </main>
        @include('rendering.partials.tracking-body')
    </body>
</html>
