<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="@yield('viewport', 'width=device-width, initial-scale=1')">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ __('ftdsk.brand') }}</title>
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
@stack('styles')</head>
<body>
<header class="bar @hasSection('nav') bar--cabinet @endif">
    <a class="bar__brand" href="{{ route('home') }}">{{ __('ftdsk.brand') }}</a>
    @hasSection('nav')
        <nav class="bar__nav">@yield('nav')</nav>
    @endif
</header>
<main class="page @yield('page-class')">
    @yield('content')
</main>
<footer class="footer">
    @include('partials.theme')
</footer>
</body>
</html>
