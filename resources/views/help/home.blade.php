<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('help.title') }} · {{ __('ftdsk.brand') }}</title>
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
</head>
<body>
<header class="bar">
    <span class="bar__brand">{{ __('ftdsk.brand') }}</span>
</header>
<main class="page page--narrow">
    <h1 class="title display-font">{{ __('help.title') }}</h1>
</main>
</body>
</html>
