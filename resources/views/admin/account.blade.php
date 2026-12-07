{{-- C1: vienos paskyros ekranas: laukai, albumai (kaip C2), kvietimai, įrenginiai. Peržiūrą įrašo AccountController.
     W4: prisijungimo nuorodos forma su šviežiu kodu (D-203, D-204). --}}
@extends('admin.layout')

@section('title', __('admin.account.title'))

@section('content')
    <h1 class="title">{{ __('admin.account.title') }}</h1>
    @include('admin._table', ['columns' => $columns, 'rows' => $rows])

    @if (session('admin_login_link_sent'))
        <p class="muted" role="status">{{ __('admin.login_link.sent') }}</p>
    @endif
    @error('login_link')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
    @if ($canSendLoginLink)
        <h2 class="label">{{ __('admin.login_link.title') }}</h2>
        <form class="form-contents" method="post" action="{{ route('admin.accounts.login-link', ['id' => $accountId]) }}">
            @csrf
            <p class="muted small">{{ __('admin.login_link.hint', ['minutes' => $loginLinkMinutes]) }}</p>
            <label class="label" for="login-link-code">{{ __('admin.step_up.code') }}</label>
            <input class="field" id="login-link-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" required autocomplete="one-time-code">
            @error('code')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <button class="button" type="submit">{{ __('admin.login_link.submit') }}</button>
        </form>
    @endif

    <h2 class="label">{{ __('admin.account.albums') }}</h2>
    @include('admin._table', ['columns' => $albumColumns, 'rows' => $albumRows, 'paginator' => $albums])

    <h2 class="label">{{ __('admin.account.invites') }}</h2>
    @include('admin._table', ['columns' => $inviteColumns, 'rows' => $inviteRows, 'paginator' => $invites])

    <h2 class="label">{{ __('admin.account.devices') }}</h2>
    @include('admin._table', ['columns' => $deviceColumns, 'rows' => $deviceRows])
@endsection
