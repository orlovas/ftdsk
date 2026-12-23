{{-- Temos perjungiklis. Be theme.js paslėptas (puslapis šviesus); be id, nes puslapyje gali būti ne vienas. --}}
<div class="theme" role="group" aria-label="{{ __('ftdsk.theme.label') }}" data-theme-switch hidden>
    @foreach (['light', 'dark'] as $theme)
        <button class="link link--button theme__option" type="button" data-theme-choice="{{ $theme }}" aria-pressed="false">{{ __('ftdsk.theme.'.$theme) }}</button>
    @endforeach
</div>
