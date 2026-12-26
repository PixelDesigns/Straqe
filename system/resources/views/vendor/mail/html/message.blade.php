@php($brand = app(\App\Core\Mail\MailBrand::class))
<x-mail::layout>
{{-- Header: the site's logo, or its name (Settings → E-mail) --}}
<x-slot:header>
<x-mail::header :url="$brand->url()">
@if ($brand->logo() !== '')
<img src="{{ $brand->logo() }}" class="logo" alt="{{ $brand->name() }}" style="max-height: 48px; max-width: 220px; height: auto; width: auto;">
@else
{{ $brand->name() }}
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ $brand->footer() }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
