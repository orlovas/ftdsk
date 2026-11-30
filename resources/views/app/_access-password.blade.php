{{-- Fotografas slaptažodį siunčia klientams, todėl jis matomas rašant (type="text"), o naršyklė nesiūlo jo įsiminti. --}}
<label class="label" for="access-{{ $name }}">{{ $label }}</label>
@if ($isSet)
    <p class="muted small" id="access-{{ $name }}-kept">{{ __('ftdsk.access.kept') }}</p>
@endif
<input class="field" id="access-{{ $name }}" name="{{ $name }}" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" @if ($isSet) aria-describedby="access-{{ $name }}-kept" @endif>
@error($name)
    <p class="error" role="alert">{{ $message }}</p>
@enderror
