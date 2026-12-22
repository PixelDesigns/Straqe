@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php($brand = app(\App\Core\Mail\MailBrand::class))
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
{{-- The brand colour inline: mail clients drop style sheets. --}}
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" style="background-color: {{ $brand->color() }}; border-color: {{ $brand->color() }}; border-top: 10px solid {{ $brand->color() }}; border-bottom: 10px solid {{ $brand->color() }}; border-left: 18px solid {{ $brand->color() }}; border-right: 18px solid {{ $brand->color() }}; color: {{ $brand->textColor() }};">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
