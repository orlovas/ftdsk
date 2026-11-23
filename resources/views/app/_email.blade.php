@if ($account->email === null)
    <form class="notice" method="post" action="{{ route('app.account.email') }}">
        @csrf
        <label class="label" for="account-email">{{ __('ftdsk.email.label') }}</label>
        <p class="muted small">{{ __('ftdsk.email.hint') }}</p>
        <div class="split">
            <input class="field" id="account-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
            <button class="button" type="submit">{{ __('ftdsk.email.save') }}</button>
        </div>
        @error('email')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
    </form>
@endif
