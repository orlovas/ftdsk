{{-- Šablonas be $preview (atvaizdavimas ne per GalleryController) – be kortelės. --}}
@isset($preview)
    @foreach ($preview['tags'] as $property => $content)
    <meta property="{{ $property }}" content="{{ $content }}">
    @endforeach
    <meta name="twitter:card" content="{{ $preview['card'] }}">
@endisset
