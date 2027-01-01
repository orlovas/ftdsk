{{-- $plusUrl yra tik tada, kai pirkimas įjungtas (billing.enabled). --}}
@if ($plusUrl !== null)
    <a href="{{ $plusUrl }}" class="landing-btn landing-btn--primary landing-plan__cta">{{ __('landing.pricing.plus.cta') }}</a>
@else
    <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary landing-plan__cta">{{ __('landing.cta.start_free') }}</a>
    <span class="landing-plan__from">{{ __('landing.pricing.plus.buy_from', $plusFrom) }}</span>
@endif
