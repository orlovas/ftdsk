{{-- Viešų puslapių poraštė. --}}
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
            <a href="{{ $pricingUrl }}">{{ __('landing.nav.pricing') }}</a>
            <a href="{{ $moveUrl }}">{{ __('landing.footer.move') }}</a>
            <a href="{{ route('legal.terms') }}">{{ __('landing.footer.terms') }}</a>
            <a href="{{ route('legal.privacy') }}">{{ __('landing.footer.privacy') }}</a>
            @if ($reportUrl !== null)
                <a href="{{ $reportUrl }}">{{ __('landing.footer.report') }}</a>
            @endif
        </div>

        {{-- Autoriai minimi tik ten, kur yra jų nuotraukos. --}}
        @if ($photoCredits ?? false)
            <p class="landing-footer__credits">{{ __('landing.footer.photo_credits') }}</p>
        @endif

        @include('partials.theme')
    </div>
</footer>
