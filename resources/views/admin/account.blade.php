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

    @if (session('admin_terms_changed'))
        <p class="muted" role="status">{{ __('admin.terms.saved') }}</p>
    @endif
    @if (session('admin_dispute_cleared'))
        <p class="muted" role="status">{{ __('admin.dispute.cleared') }}</p>
    @endif
    @error('dispute')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
    @if ($canClearDispute)
        <h2 class="label">{{ __('admin.dispute.title') }}</h2>
        <form class="form-contents" method="post" action="{{ route('admin.accounts.dispute.clear', ['id' => $accountId]) }}">
            @csrf
            <p class="muted small">{{ __('admin.dispute.hint', ['date' => $disputedAt]) }}</p>
            @include('admin._step_up', ['id' => 'dispute-code'])
            <button class="button" type="submit">{{ __('admin.dispute.submit') }}</button>
        </form>
    @endif
    @if (session('admin_export_requested'))
        <p class="muted" role="status">{{ __('admin.export.requested') }}</p>
    @endif
    @error('export')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
    @if ($canRequestExport)
        <h2 class="label">{{ __('admin.export.title') }}</h2>
        <form class="form-contents" method="post" action="{{ route('admin.accounts.export', ['id' => $accountId]) }}">
            @csrf
            <p class="muted small">{{ __('admin.export.hint', ['days' => $exportEveryDays]) }}</p>
            @if ($lastExport !== null)
                <p class="muted small">{{ $lastExport }}</p>
            @endif
            <label class="label" for="export-reason">{{ __('admin.export.reason_label') }}</label>
            <select class="field" id="export-reason" name="reason" required>
                @foreach ($exportReasons as $reason)
                    <option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ __('admin.export.reason.'.$reason->value) }}</option>
                @endforeach
            </select>
            @error('reason')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @include('admin._step_up', ['id' => 'export-code'])
            <button class="button" type="submit">{{ __('admin.export.submit') }}</button>
        </form>
    @endif
    @error('terms')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
    @if ($canChangeTerms)
        <h2 class="label">{{ __('admin.terms.title') }}</h2>
        <form class="form-contents" method="post" action="{{ route('admin.accounts.terms', ['id' => $accountId]) }}">
            @csrf
            <p class="muted small">{{ __('admin.terms.effective', [
                'plan' => $effectiveLimits['plan'],
                'quota' => $effectiveLimits['quota'] === null ? __('admin.terms.unlimited') : $effectiveLimits['quota'].' GB',
                'file' => $effectiveLimits['max_file'],
                'devices' => $effectiveLimits['max_devices'],
            ]) }}</p>
            <p class="muted small">{{ __('admin.terms.hint') }}</p>
            <label class="label" for="terms-plan">{{ __('admin.terms.plan') }}</label>
            <select class="field" id="terms-plan" name="plan" required>
                @foreach (['free', 'plus'] as $plan)
                    <option value="{{ $plan }}" @selected(old('plan', $terms['plan']) === $plan)>{{ $plan }}</option>
                @endforeach
            </select>
            @error('plan')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-plan-until">{{ __('admin.terms.plan_until') }}</label>
            <input class="field" id="terms-plan-until" name="plan_until" type="text" inputmode="numeric" placeholder="2028-03-31" value="{{ old('plan_until', $terms['plan_until']) }}" autocomplete="off">
            @error('plan_until')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-quota">{{ __('admin.terms.quota_gb') }}</label>
            <input class="field" id="terms-quota" name="quota_gb" type="text" inputmode="decimal" value="{{ old('quota_gb', $terms['quota_gb']) }}" autocomplete="off">
            @error('quota_gb')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-file">{{ __('admin.terms.max_file_mb') }}</label>
            <input class="field" id="terms-file" name="max_file_mb" type="text" inputmode="numeric" value="{{ old('max_file_mb', $terms['max_file_mb']) }}" autocomplete="off">
            @error('max_file_mb')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-devices">{{ __('admin.terms.max_devices') }}</label>
            <input class="field" id="terms-devices" name="max_devices" type="text" inputmode="numeric" value="{{ old('max_devices', $terms['max_devices']) }}" autocomplete="off">
            @error('max_devices')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-note">{{ __('admin.terms.note') }}</label>
            <input class="field" id="terms-note" name="limits_note" type="text" maxlength="200" value="{{ old('limits_note', $terms['limits_note']) }}" autocomplete="off">
            @error('limits_note')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <label class="label" for="terms-referred">{{ __('admin.terms.referred_by') }}</label>
            <input class="field" id="terms-referred" name="referred_by" type="text" maxlength="100" value="{{ old('referred_by', $terms['referred_by']) }}" autocomplete="off">
            @error('referred_by')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            @include('admin._step_up', ['id' => 'terms-code'])
            <button class="button" type="submit">{{ __('admin.terms.submit') }}</button>
        </form>
    @endif

    <h2 class="label">{{ __('admin.account.albums') }}</h2>
    @include('admin._table', ['columns' => $albumColumns, 'rows' => $albumRows, 'paginator' => $albums])

    <h2 class="label">{{ __('admin.account.invites') }}</h2>
    @include('admin._table', ['columns' => $inviteColumns, 'rows' => $inviteRows, 'paginator' => $invites])

    <h2 class="label">{{ __('admin.account.devices') }}</h2>
    @include('admin._table', ['columns' => $deviceColumns, 'rows' => $deviceRows])
@endsection
