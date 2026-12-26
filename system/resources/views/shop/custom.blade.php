{{-- What the customer gave for a product made to order: texts, and the names of the files. --}}
@foreach ($custom as $given)
    <span class="shop-variant shop-pre">{{ $given['label'] }}: {{ $given['value'] }}</span>
@endforeach
