<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('landing.meta.title') }}</title>
    <meta name="description" content="{{ __('landing.meta.description', ['price' => $priceMonthly]) }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    @foreach ($alternates as $alternate)
        <link rel="alternate" hreflang="{{ $alternate['locale'] }}" href="{{ $alternate['url'] }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $defaultUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('landing.meta.title') }}">
    <meta property="og:description" content="{{ __('landing.meta.description', ['price' => $priceMonthly]) }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    @if ($ogImage !== null)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <link rel="preload" href="{{ asset('fonts/archivo-var.woff2') }}" as="font" type="font/woff2" crossorigin>
    @if (! empty($coverPreload))
        <link rel="preload" as="image" href="{{ $coverPreload['href'] }}" imagesrcset="{{ $coverPreload['srcset'] }}" imagesizes="{{ $coverPreload['sizes'] }}" type="image/webp" fetchpriority="high">
    @endif
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
    {{-- Albumo ekrano iliustracija piešiama tikro ekrano stiliais. --}}
    <link rel="stylesheet" href="{{ asset('css/album.css') }}">
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
</head>
<body class="landing">
@yield('content')
</body>
</html>
