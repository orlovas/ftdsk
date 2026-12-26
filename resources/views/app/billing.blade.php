@extends('layouts.account-form')

{{-- „Rinktis“ – tik kai iš tikrųjų yra ką rinktis; turinčiam prenumeratą tai tarifo puslapis. --}}
@section('title', $form && $sub === null && ! $incomplete ? __('billing.title') : __('ftdsk.nav.billing'))
@if ($form && $sub === null && ! $incomplete)
    @section('lead', __('billing.only_lithuania'))
@endif

@section('form')
    <div class="form__notes">
        @foreach (['purchase', 'gateway', 'subscription', 'interval'] as $key)
            @error($key)
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        @endforeach

        @if ($disputed)
            <p>{{ __('billing.disputed') }}</p>
        @endif

        {{-- Po atsisakymo prenumeratos bloko nebėra, todėl žinutė rodoma čia. --}}
        @if ($sub === null && session('billing_done') === 'withdrawn')
            <p role="status">{{ __('billing.sub.done.withdrawn') }}</p>
        @endif

        @if ($sub !== null)
            {{-- Prenumerata – savo grupėmis žemiau. --}}
        @elseif ($incomplete)
            <p>{{ __('billing.incomplete') }}</p>
        @elseif ($subscribed)
            <p>{{ __('billing.subscribed') }}</p>
        @elseif ($termsBlocked)
            <p>{{ __('billing.unavailable_now') }}</p>
        @elseif (! $form && ! $disputed)
            <p>{{ $opens ?? __('billing.not_needed') }}</p>
        @endif
    </div>

    @if ($sub !== null)
        @include('app._billing-subscription')
    @elseif ($form && ! $incomplete && ! $subscribed && ! $termsBlocked)
        <form class="form__groups" method="post" action="{{ route('app.billing.checkout') }}" novalidate>
            @csrf

            <section class="form__group" aria-labelledby="billing-plan">
                <h2 class="form__label" id="billing-plan">{{ __('billing.plan') }}</h2>
                <div class="form__content">
                    <fieldset class="choices">
                        <legend class="visually-hidden">{{ __('billing.plan') }}</legend>
                        <ul class="rows">
                            @foreach ($rows as $row)
                                <li class="rows__item">
                                    <div class="rows__main">
                                        <label class="choice__label">
                                            <input type="radio" name="interval" value="{{ $row['interval']->value }}" aria-describedby="billing-window-{{ $row['interval']->value }}" @checked(old('interval', 'month') === $row['interval']->value)>
                                            {{ $row['label'] }}
                                        </label>
                                        <p class="choice__hint muted small" id="billing-window-{{ $row['interval']->value }}">{{ $row['window'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @error('interval')
                            <p class="error" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>
                </div>
            </section>

            <section class="form__group" aria-labelledby="billing-buyer">
                <h2 class="form__label" id="billing-buyer">{{ __('billing.buyer.legend') }}</h2>
                <div class="form__content stack">
                    <fieldset class="choices stack__field">
                        <legend class="visually-hidden">{{ __('billing.buyer.legend') }}</legend>
                        <ul class="rows">
                            <li class="rows__item">
                                <div class="rows__main">
                                    <label class="choice__label">
                                        <input type="radio" name="buyer_type" value="person" @checked(old('buyer_type', $profile?->buyer_type->value ?? 'person') === 'person')>
                                        {{ __('billing.buyer.person') }}
                                    </label>
                                    <div class="choice__extra">
                                        <label class="choice__label form__choice">
                                            <input type="checkbox" name="immediate_start" value="1" @checked(old('immediate_start')) @error('immediate_start') aria-invalid="true" @enderror>
                                            <span>{{ __('billing.consent.immediate_start') }}</span>
                                        </label>
                                        @error('immediate_start')
                                            <p class="error" role="alert">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </li>
                            <li class="rows__item">
                                <div class="rows__main">
                                    <label class="choice__label">
                                        <input type="radio" name="buyer_type" value="company" @checked(old('buyer_type', $profile?->buyer_type->value ?? 'person') === 'company')>
                                        {{ __('billing.buyer.company') }}
                                    </label>
                                    <p class="choice__hint muted small">{{ __('billing.buyer.company_no_withdrawal') }}</p>
                                    <div class="choice__extra">
                                        @include('app._billing-field', ['name' => 'company_code', 'label' => __('billing.field.company_code'), 'value' => $profile?->company_code, 'max' => config('ftdsk.billing.field_max.company_code')])
                                        @include('app._billing-field', ['name' => 'vat_code', 'label' => __('billing.field.vat_code'), 'value' => $profile?->vat_code, 'max' => config('ftdsk.billing.field_max.vat_code')])
                                        @include('app._billing-field', ['name' => 'address', 'label' => __('billing.field.address'), 'value' => $profile?->address, 'max' => config('ftdsk.billing.field_max.address')])
                                    </div>
                                </div>
                            </li>
                        </ul>
                        @error('buyer_type')
                            <p class="error" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>

                    @include('app._billing-field', ['name' => 'name', 'label' => __('billing.field.name'), 'value' => $profile?->name, 'max' => config('ftdsk.billing.field_max.name')])

                    <div class="stack stack--tight">
                        <label class="label" for="billing-country">{{ __('billing.field.country') }}</label>
                        <select class="field stack__field" id="billing-country" name="country" @error('country') aria-invalid="true" @enderror>
                            @foreach ($countries as $code => $country)
                                <option value="{{ $code }}" @selected(old('country', $profile?->country ?? array_key_first($countries)) === $code)>{{ $country }}</option>
                            @endforeach
                        </select>
                        @error('country')
                            <p class="error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="form__group" aria-labelledby="billing-pay">
                <h2 class="form__label" id="billing-pay">{{ __('billing.pay') }}</h2>
                <div class="form__content stack">
                    <div>
                        <label class="choice__label form__choice">
                            <input type="checkbox" name="terms" value="1" @checked(old('terms')) @error('terms') aria-invalid="true" @enderror>
                            <span>{{ __('billing.consent.terms') }} <a class="legal__link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">{{ __('billing.terms_link') }}</a> · <a class="legal__link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">{{ __('billing.privacy_link') }}</a></span>
                        </label>
                        @error('terms')
                            <p class="error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <button class="button" type="submit">{{ __('billing.submit') }}</button>
                </div>
            </section>
        </form>
    @endif

    @if ($lastInvoice !== null)
        <section class="form__group" aria-labelledby="billing-invoices">
            <h2 class="form__label" id="billing-invoices">{{ __('invoice.list.title') }}</h2>
            <div class="form__content">
                <ul class="rows">
                    @include('app._invoice-row', ['invoice' => $lastInvoice])
                </ul>
                <a class="link" href="{{ route('app.billing.invoices') }}">{{ __('invoice.list.all') }}</a>
            </div>
        </section>
    @endif

    @if ($sub !== null)
        @include('app._billing-cancel')
    @endif
@endsection
