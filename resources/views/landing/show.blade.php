@extends('layouts.landing')

@section('content')
    <header class="landing-wrap landing-header">
        <a href="{{ $canonicalUrl }}" class="display-font landing-brand">{{ __('ftdsk.brand') }}</a>
        <nav aria-label="{{ __('landing.nav.label') }}" class="landing-nav">
            <a href="#pavyzdys" class="landing-hide-m">{{ __('landing.nav.sample') }}</a>
            <a href="#galimybes" class="landing-hide-m">{{ __('landing.nav.features') }}</a>
            <a href="#kainos" class="landing-hide-m">{{ __('landing.nav.pricing') }}</a>
            <a href="{{ $switchLocaleUrl }}" hreflang="{{ $switchLocaleCode }}" class="landing-nav__lang">{{ __('landing.nav.switch_lang') }}</a>
            <a href="{{ route('login') }}">{{ __('landing.nav.login') }}</a>
            <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary landing-btn--sm">{{ __('landing.cta.start_free') }}</a>
        </nav>
    </header>

    <main class="landing-main">
        <section class="landing-wrap landing-hero">
            <h1 class="display-font landing-hero__title">{{ __('landing.hero.title_line_1') }}<br>{{ __('landing.hero.title_line_2', ['price' => $priceMonthly]) }}</h1>
            <p class="landing-hero__clarify">{{ __('landing.hero.unlimited_note') }} <a href="{{ route('beta.terms') }}">{{ __('landing.footer.terms') }}</a></p>
            <div class="landing-hero__row">
                <p class="landing-hero__lead">{{ __('landing.hero.lead') }}</p>
                <div class="landing-hero__actions">
                    <div class="landing-hero__buttons">
                        <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary">{{ __('landing.cta.start_free') }}</a>
                        <a href="{{ $demoUrl }}" class="landing-btn landing-btn--secondary">{{ __('landing.hero.cta_secondary') }}</a>
                    </div>
                    <span class="landing-hero__note">{{ __('landing.hero.note', ['free' => $freeQuota]) }}</span>
                </div>
            </div>
        </section>
    </main>

    <footer class="landing-footer">
        <div class="landing-wrap landing-footer__inner">
            <div class="landing-footer__col">
                <span class="display-font landing-footer__brand">{{ __('ftdsk.brand') }}</span>
                @if ($companyName !== null)
                    <span>{{ __('landing.footer.company_country', ['company' => $companyName]) }}</span>
                @endif
            </div>

            @if ($contactEmail !== null || $contactPhone !== null)
                <div class="landing-footer__col">
                    @if ($contactEmail !== null)
                        <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                    @endif
                    @if ($contactPhone !== null)
                        @if ($contactPhoneHref !== null)
                            <a href="{{ $contactPhoneHref }}">{{ $contactPhone }}</a>
                        @else
                            <span>{{ $contactPhone }}</span>
                        @endif
                    @endif
                </div>
            @endif

            <div class="landing-footer__col">
                <a href="{{ route('beta.terms') }}">{{ __('landing.footer.terms') }}</a>
                @if ($reportUrl !== null)
                    <a href="{{ $reportUrl }}">{{ __('landing.footer.report') }}</a>
                @endif
            </div>
        </div>
    </footer>
@endsection
