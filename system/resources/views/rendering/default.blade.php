<article class="cms-default{{ $top === null ? '' : " cms-{$kind}" }}">
    @if ($top === null)
        <h1>{{ $entry->title }}</h1>
    @else
        {!! $top !!}
    @endif
    @if ($top === null && ($date || $author))
        <p class="cms-meta">{{ collect([$date, $author])->filter()->implode(' · ') }}</p>
    @endif
    @foreach ($fields as $field)
        <section>
            @if ($field['kind'] === 'html')
                {!! $field['value'] !!}
            @elseif ($field['kind'] === 'images')
                @foreach ($field['value'] as $image)
                    <figure><img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" @if ($image['width']) width="{{ $image['width'] }}" height="{{ $image['height'] }}" @endif loading="lazy" decoding="async"></figure>
                @endforeach
            @else
                <h2 class="cms-label">{{ $field['label'] }}</h2>
                <p>{!! nl2br(e($field['value'])) !!}</p>
            @endif
        </section>
    @endforeach
</article>
