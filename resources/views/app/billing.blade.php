@extends('layouts.app')

@section('title', __('billing.title'))
@section('page-class', 'page--narrow')

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <h1 class="title">{{ __('billing.title') }}</h1>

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
        @include('app._billing-subscription')
    @elseif ($incomplete)
        <p>{{ __('billing.incomplete') }}</p>
    @elseif ($subscribed)
        <p>{{ __('billing.subscribed') }}</p>
    @elseif ($termsBlocked)
        <p>{{ __('billing.unavailable_now') }}</p>
    @elseif (! $form)
        @if (! $disputed)
            <p>{{ $opens ?? __('billing.not_needed') }}</p>
        @endif
    @else
        <p class="muted">{{ __('billing.only_lithuania') }}</p>

        <form class="form-contents" method="post" action="{{ route('app.billing.checkout') }}" novalidate>
            @csrf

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

            <fieldset class="choices">
                <legend class="visually-hidden">{{ __('billing.buyer.legend') }}</legend>
                <ul class="rows">
                    <li class="rows__item">
                        <div class="rows__main">
                            <label class="choice__label">
                                <input type="radio" name="buyer_type" value="person" @checked(old('buyer_type', $profile?->buyer_type->value ?? 'person') === 'person')>
                                {{ __('billing.buyer.person') }}
                            </label>
                            <div class="choice__extra">
                                <label class="choice__label">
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

            <div>
                <label class="choice__label">
                    <input type="checkbox" name="terms" value="1" @checked(old('terms')) @error('terms') aria-invalid="true" @enderror>
                    <span>{{ __('billing.consent.terms') }} <a class="legal__link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">{{ __('billing.terms_link') }}</a> · <a class="legal__link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">{{ __('billing.privacy_link') }}</a></span>
                </label>
                @error('terms')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button class="button" type="submit">{{ __('billing.submit') }}</button>
        </form>
    @endif

    @if ($hasInvoices)
        <p><a class="link" href="{{ route('app.billing.invoices') }}">{{ __('invoice.list.title') }}</a></p>
    @endif
@endsection
