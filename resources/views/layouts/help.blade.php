{{-- Pagalbos serverio puslapiai: indeksuojami (be noindex), be formų ir slapukų. $alternates – to paties puslapio keliai. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ __('ftdsk.brand') }}</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    <script src="{{ asset('js/theme.js') }}"></script>
    <script src="{{ asset('js/help.js') }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
    <link rel="stylesheet" href="{{ asset('css/help.css') }}">
</head>
<body class="help-body">
<header class="help-wrap help-head">
    <a class="help-brand display-font" href="/{{ app()->getLocale() }}">{{ __('ftdsk.brand') }} <span>{{ __('help.title') }}</span></a>
    <nav class="help-nav" aria-label="{{ __('help.menu') }}">
        @foreach ($alternates as $locale => $path)
            @if ($locale !== app()->getLocale())
                <a class="muted" href="/{{ $path }}" hreflang="{{ $locale }}" lang="{{ $locale }}">{{ \Illuminate\Support\Str::upper($locale) }}</a>
            @endif
        @endforeach
        @include('partials.theme')
        <a href="{{ \App\Support\Subdomains::address(\App\Support\Subdomains::mainHost(), '/login') }}">{{ __('landing.nav.login') }}</a>
    </nav>
</header>
<main class="help-wrap help-main">
    @yield('content')
</main>
<footer class="help-wrap help-foot">
    @if (filled(config('ftdsk.landing.company_name')))
        <span>{{ __('landing.footer.company_country', ['company' => config('ftdsk.landing.company_name')]) }}</span>
    @endif
    @foreach (['/salygos' => 'terms', '/privatumas' => 'privacy', '/pranesti' => 'report'] as $path => $name)
        <a href="{{ \App\Support\Subdomains::address(\App\Support\Subdomains::mainHost(), $path) }}">{{ __('landing.footer.'.$name) }}</a>
    @endforeach
</footer>
</body>
</html>
