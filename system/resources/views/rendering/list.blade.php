<section class="cms-default {{ $cards === null ? 'cms-list' : 'cms-products' }}">
    <h1>{{ $page->title }}</h1>
    @if ($page->description !== '')
        <p class="cms-meta">{{ $page->description }}</p>
    @endif
    @if ($page->search !== null || $page->template === 'search')
        <form class="cms-search" action="{{ app(\App\Content\PublicUrls::class)->to(\App\Rendering\Pages\ListPages::SEARCH) }}" method="get" role="search">
            <input type="search" name="q" value="{{ $page->search }}" aria-label="{{ __('public.search_label') }}" placeholder="{{ __('public.search_label') }}">
            @if ($page->within !== [])
                <input type="hidden" name="in" value="{{ implode(',', $page->within) }}">
            @endif
            @if ($page->any)
                <input type="hidden" name="any" value="1">
            @endif
            <button type="submit">{{ __('public.search_button') }}</button>
        </form>
    @endif
    @if ($cards !== null)
        <div class="cms-products-body"@if ($filter !== '') data-filter @endif>
            {!! $filter !!}
            <div>{!! $cards !!}@if ($cards === '')<p>{{ __($page->isFiltered() ? 'public.list_filtered_empty' : 'public.list_empty') }}</p>@endif</div>
        </div>
    @endif
    @forelse ($items as $item)
        <article>
            <h2><a href="{{ $item['url'] }}">{{ $item['title'] }}</a></h2>
            @if ($item['date'])
                <p class="cms-meta">{{ $item['date'] }}</p>
            @endif
            @if ($item['excerpt'] !== '')
                <p>{{ $item['excerpt'] }}</p>
            @endif
        </article>
    @empty
        @if ($cards === null && ($page->search !== null || $page->template !== 'search'))
            <p>{{ __('public.list_empty') }}</p>
        @endif
    @endforelse
    @if ($links !== [])
        <nav class="b-pagination cms-pagination" aria-label="{{ __('public.pagination') }}">
            @foreach ($links as $link)
                @if ($link['current'])
                    <span aria-current="page">{{ $link['label'] }}</span>
                @else
                    <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                @endif
            @endforeach
        </nav>
    @endif
</section>
