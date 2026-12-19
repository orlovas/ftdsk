@php($id = 'billing-'.str_replace('_', '-', $name))
<div class="stack stack--tight">
    <label class="label" for="{{ $id }}">{{ $label }}</label>
    <input class="field stack__field" id="{{ $id }}" name="{{ $name }}" type="text" value="{{ old($name, $value ?? '') }}" maxlength="{{ $max }}" autocomplete="off" @error($name) aria-invalid="true" @enderror>
    @error($name)
        <p class="error" role="alert">{{ $message }}</p>
    @enderror
</div>
