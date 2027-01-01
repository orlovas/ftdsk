{{-- „Dažni klausimai“: <details> be JS, pirmas atidarytas. FAQPage žymėjimo nėra. Skaičius atsakymams paduoda valdiklis. --}}
<section id="klausimai" class="landing-wrap landing-section landing-faq">
    <h2 class="display-font landing-h2 landing-h2--sm">{{ __('landing.faq.title') }}</h2>
    @foreach (__('landing.faq.items', $faqNumbers) as $key => $item)
        <details class="landing-faq__item" @if ($loop->first) open @endif>
            <summary class="landing-faq__question">{{ $item['q'] }}</summary>
            <p class="landing-faq__answer">{{ $item['a'] }}@if ($key === 'move' && ! $billingEnabled) {{ __('landing.pricing.plus.buy_from', $plusFrom) }}@endif</p>
        </details>
    @endforeach
</section>
