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
            @include('admin._step_up', ['id' => 'login-link-code'])
            <button class="button" type="submit">{{ __('admin.login_link.submit') }}</button>
        </form>
    @endif

    @if (session('admin_email_change_sent'))
        <p class="muted" role="status">{{ __('admin.email_change.sent') }}</p>
    @endif
    @if ($canChangeEmail)
        <h2 class="label">{{ __('admin.email_change.title') }}</h2>
        <form class="form-contents" method="post" action="{{ route('admin.accounts.email-change', ['id' => $accountId]) }}">
            @csrf
            <p class="muted small">{{ __('admin.email_change.hint', ['hours' => $emailChangeHours]) }}</p>
            <label class="label" for="email-change-new">{{ __('admin.email_change.new_email') }}</label>
            <input class="field" id="email-change-new" name="new_email" type="email" value="{{ old('new_email') }}" required autocomplete="off">
            @error('new_email')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @include('admin._step_up', ['id' => 'email-change-code'])
            <button class="button" type="submit">{{ __('admin.email_change.submit') }}</button>
        </form>
    @endif

    <h2 class="label">{{ __('admin.account.albums') }}</h2>
    @include('admin._table', ['columns' => $albumColumns, 'rows' => $albumRows, 'paginator' => $albums])

    <h2 class="label">{{ __('admin.account.invites') }}</h2>
    @include('admin._table', ['columns' => $inviteColumns, 'rows' => $inviteRows, 'paginator' => $invites])

    <h2 class="label">{{ __('admin.account.devices') }}</h2>
    @include('admin._table', ['columns' => $deviceColumns, 'rows' => $deviceRows])
@endsection
