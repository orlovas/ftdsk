{{-- Šviežias TOTP kodas rašymo veiksmo formoje (D-203): vienas laukas visoms veiksmų formoms. Parametras: $id. --}}
<label class="label" for="{{ $id }}">{{ __('admin.step_up.code') }}</label>
<input class="field" id="{{ $id }}" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" required autocomplete="one-time-code">
@error('code')
    <p class="error" role="alert">{{ $message }}</p>
@enderror
