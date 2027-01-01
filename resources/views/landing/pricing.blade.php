@extends('layouts.landing')

{{-- „/kainos“: abu planai eilutė po eilutės ir tai, kas nutinka ftdsk+ pasibaigus. Skaičiai – iš valdiklio. --}}
@section('content')
    @include('landing.partials.header')

    <main class="landing-main">
        <section class="landing-wrap landing-page">
            <h1 class="display-font landing-h2">{{ __('landing.pricing_page.title') }}</h1>
            <p class="landing-page__lead">{{ __('landing.pricing_page.lead', ['company' => $companyName]) }}</p>

            <table class="landing-table">
                <thead>
                    <tr>
                        <td></td>
                        <th scope="col">{{ __('landing.pricing.free.name') }}</th>
                        <th scope="col">{{ __('landing.pricing.plus.name') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (__('landing.pricing_page.rows', $numbers + ['zero' => $priceFree, 'monthly' => $priceMonthly, 'yearly' => $priceYearly, 'savings' => $yearlySavings ?? '']) as $key => $row)
                        <tr>
                            <th scope="row">{{ $row['label'] }}</th>
                            <td>{{ $row['free'] }}</td>
                            <td>{{ $key === 'year' && $yearlySavings === null ? $priceYearly : $row['plus'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="landing-page__actions">
                {{-- Kol pirkimas išjungtas, ftdsk+ mygtukas ir yra registracija – antro tokio pat nereikia. --}}
                @if ($plusUrl !== null)
                    <a href="{{ $signupUrl }}" class="landing-btn landing-btn--secondary">{{ __('landing.pricing.free.cta') }}</a>
                @endif
                @include('landing.partials.plus-cta')
            </div>

            <div class="landing-two landing-page__blocks">
                <div>
                    <h2 class="landing-page__sub">{{ __('landing.pricing_page.credit.title') }}</h2>
                    <p>{{ __('landing.pricing_page.credit.text', $numbers) }}</p>
                </div>
                <div>
                    <h2 class="landing-page__sub">{{ __('landing.pricing_page.ended.title') }}</h2>
                    <p>{{ __('landing.pricing_page.ended.text', $numbers) }} {{ \Illuminate\Support\Str::ucfirst(__('landing.pricing.notes.ended_text', $numbers)) }}</p>
                </div>
                <div>
                    <h2 class="landing-page__sub">{{ __('landing.pricing_page.missing.title') }}</h2>
                    <p>{{ __('landing.pricing_page.missing.text') }}</p>
                </div>
                <div>
                    <h2 class="landing-page__sub">{{ __('landing.pricing_page.buyers.title') }}</h2>
                    <p>{{ __('landing.pricing_page.buyers.text') }}</p>
                </div>
            </div>
        </section>
    </main>

    @include('landing.partials.footer')
@endsection
