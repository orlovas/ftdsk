@php($value = old($name, $account->{$name}))
<div class="stack stack--tight">
    <label class="label" for="profile-{{ $name }}">{{ $label }}</label>
    <input class="field stack__field" id="profile-{{ $name }}" name="{{ $name }}" type="text" value="{{ is_string($value) ? $value : '' }}"
           inputmode="{{ $inputmode }}" autocapitalize="{{ $inputmode === 'url' ? 'none' : 'words' }}" spellcheck="false"
           aria-describedby="profile-{{ $name }}-hint" @error($name) aria-invalid="true" @enderror>
    <p class="muted small" id="profile-{{ $name }}-hint">{{ $hint }}</p>
    @error($name)
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
</div>
