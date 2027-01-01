@extends('layouts.landing')

{{-- „/perkelti-galerijas“: perėjimas iš kitos paslaugos. Perkeliame rankiniu būdu, termino nežadame (D-280). --}}
@section('content')
    @include('landing.partials.header')

    <main class="landing-main">
        <section class="landing-wrap landing-page">
            <h1 class="display-font landing-h2">{{ __('landing.move.title') }}</h1>
            <p class="landing-page__lead">{{ __('landing.move.lead') }}</p>

            <h2 class="landing-page__sub">{{ __('landing.move.how') }}</h2>
            <ol class="landing-steps">
                @foreach (__('landing.move.steps') as $step)
                    <li><b>{{ $step['title'] }}</b> {{ $step['text'] }}</li>
                @endforeach
            </ol>

            <div class="landing-two landing-page__blocks">
                @foreach (__('landing.move.blocks', $numbers) as $block)
                    <div>
                        <h2 class="landing-page__sub">{{ $block['title'] }}</h2>
                        <p>{{ $block['text'] }}</p>
                    </div>
                @endforeach
            </div>

            <p>{{ __('landing.move.by_hand') }}</p>
            <div class="landing-page__actions">
                @if ($contactEmail !== null)
                    <a href="mailto:{{ $contactEmail }}" class="landing-btn landing-btn--primary">{{ __('landing.move.write') }}</a>
                @endif
                <a href="{{ $signupUrl }}" class="landing-btn landing-btn--secondary">{{ __('landing.cta.start_free') }}</a>
            </div>
        </section>
    </main>

    @include('landing.partials.footer')
@endsection
