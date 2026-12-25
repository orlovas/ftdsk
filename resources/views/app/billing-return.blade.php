@extends('layouts.account-form')

@section('title', __('ftdsk.nav.billing'))

@section('form')
    <div class="form__notes">
        <p>{{ __('billing.return.waiting') }}</p>
        <p><a class="link" href="{{ route('app.albums') }}">{{ __('billing.return.back') }}</a></p>
    </div>
@endsection
