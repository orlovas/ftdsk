{{-- Viešų puslapių šapka. --}}
<header class="landing-wrap landing-header">
    <a href="{{ $homeUrl }}" class="display-font landing-brand">{{ __('ftdsk.brand') }}</a>
    <nav aria-label="{{ __('landing.nav.label') }}" class="landing-nav">
        <a href="{{ $anchorBase }}#pavyzdys" class="landing-hide-m">{{ __('landing.nav.sample') }}</a>
        <a href="{{ $anchorBase }}#galimybes" class="landing-hide-m">{{ __('landing.nav.features') }}</a>
        <a href="{{ $pricingUrl }}">{{ __('landing.nav.pricing') }}</a>
        <a href="{{ $switchLocaleUrl }}" hreflang="{{ $switchLocaleCode }}" class="landing-nav__lang">{{ __('landing.nav.switch_lang') }}</a>
        <a href="{{ route('login') }}">{{ __('landing.nav.login') }}</a>
        <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary landing-btn--sm">
            <span class="landing-hide-m">{{ __('landing.cta.start_free') }}</span>
            <span class="landing-only-m">{{ __('landing.cta.start_short') }}</span>
        </a>
    </nav>
</header>
