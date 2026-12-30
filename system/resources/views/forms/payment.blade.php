{{-- The page of a form's payment (FormPayments::show). --}}
<style>{!! trim((string) file_get_contents(resource_path('payments/pay.css'))) !!}</style>
<div class="pay"@if ($measured !== null && $back === '1') data-cms-done @endif>
    <h1>{{ $title }}</h1>
    @if ($status === 'paid')
        <p class="pay-pre">{{ $success }}</p>
    @endif
    @include('payments.state')
    @if ($status === 'paid' && $next !== '')
        <p><a class="b-button" href="{{ $next }}">{{ __('payments_public.next') }}</a></p>
    @endif
</div>
@if ($measured !== null)
    {{-- For the measuring codes, if the visitor agreed to them (rendering/partials/measure-frame). --}}
    <script type="application/json" data-cms-measure>{!! json_encode($measured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
