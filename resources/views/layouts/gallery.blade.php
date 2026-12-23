<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="@yield('viewport', 'width=device-width, initial-scale=1')">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
    @yield('head')
</head>
<body class="@yield('body_class', 'gallery')">
@yield('content')
</body>
</html>
