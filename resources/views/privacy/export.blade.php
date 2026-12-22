<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        <meta charset="utf-8">
        <title>{{ __('core.privacy.export_title', ['email' => $email]) }}</title>
        <style>body{max-width:46rem;margin:2rem auto;padding:0 1rem;font:16px/1.5 system-ui,sans-serif;color:#1f1f1f}h1{font-size:1.5rem}h2{margin-top:2rem;font-size:1.2rem}section{margin:1rem 0;padding:1rem;border:1px solid #ddd;border-radius:.5rem}dl{display:grid;grid-template-columns:minmax(8rem,auto) 1fr;gap:.25rem 1rem;margin:.5rem 0 0}dt{color:#666}dd{margin:0;white-space:pre-wrap}.meta{color:#666;font-size:.9rem}</style>
    </head>
    <body>
        <h1>{{ __('core.privacy.export_title', ['email' => $email]) }}</h1>
        <p class="meta">{{ __('core.privacy.export_intro', ['site' => config('app.name'), 'date' => $date->format('Y-m-d H:i')]) }}</p>
        @foreach ($found as $source)
            <h2>{{ $source['label'] }} ({{ count($source['items']) }})</h2>
            @forelse ($source['items'] as $item)
                <section>
                    <strong>{{ $item['title'] }}</strong>
                    <span class="meta">· {{ $item['date'] }}</span>
                    <dl>
                        @foreach ($item['fields'] as $label => $value)
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value }}</dd>
                        @endforeach
                        @if ($item['files'] !== [])
                            <dt>{{ __('core.privacy.files') }}</dt>
                            <dd>{{ implode(', ', array_column($item['files'], 'name')) }}</dd>
                        @endif
                    </dl>
                </section>
            @empty
                <p class="meta">{{ __('core.privacy.nothing') }}</p>
            @endforelse
        @endforeach
    </body>
</html>
