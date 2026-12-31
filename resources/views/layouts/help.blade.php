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
    <link rel="stylesheet" href="{{ asset('css/ftdsk.css') }}">
@stack('styles')</head>
<body>
<header class="bar help-head">
    <a class="bar__brand" href="/{{ app()->getLocale() }}">{{ __('ftdsk.brand') }} <span class="help-head__name">{{ __('help.title') }}</span></a>
    <nav class="bar__nav" aria-label="{{ __('help.menu') }}">
        @foreach ($alternates as $locale => $path)
            @if ($locale !== app()->getLocale())
                <a class="link" href="/{{ $path }}" hreflang="{{ $locale }}" lang="{{ $locale }}">{{ \Illuminate\Support\Str::upper($locale) }}</a>
            @endif
        @endforeach
        <a class="link" href="{{ \App\Support\Subdomains::address(\App\Support\Subdomains::mainHost(), '/login') }}">{{ __('landing.nav.login') }}</a>
    </nav>
</header>
<main class="page help">
    @yield('content')
</main>
<footer class="footer help-foot">
    @if (filled(config('ftdsk.landing.company_name')))
        <span>{{ __('landing.footer.company_country', ['company' => config('ftdsk.landing.company_name')]) }}</span>
    @endif
    @foreach (['/salygos' => 'terms', '/privatumas' => 'privacy', '/pranesti' => 'report'] as $path => $name)
        <a class="link" href="{{ \App\Support\Subdomains::address(\App\Support\Subdomains::mainHost(), $path) }}">{{ __('landing.footer.'.$name) }}</a>
    @endforeach
    @include('partials.theme')
</footer>
</body>
</html>
