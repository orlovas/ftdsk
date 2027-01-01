{{--
    Iškylantis langas arba meniu (public/js/popover.js). Atidaro elementas su data-pop-open="{id}" ir aria-expanded="false".
    Plačiame lange stovi prie jo (su end – lygiuojamas pagal mygtuko dešinę), siaurame – lapas iš apačios su antrašte ir „Uždaryti“.
--}}
@props(['id', 'heading', 'menu' => false, 'end' => false])
<div {{ $attributes->class(['pop', 'pop--menu' => $menu]) }} id="{{ $id }}" popover="manual" role="{{ $menu ? 'menu' : 'dialog' }}" aria-label="{{ $heading }}" tabindex="-1" @if ($end) data-pop-end @endif>
    {{-- Antraštė matoma tik lape iš apačios (ftdsk.css); meniu rodyklės į „Uždaryti“ neina – tai ne meniu eilutė. --}}
    <div class="pop__head">
        <span class="pop__title">{{ $heading }}</span>
        <button class="ghost" type="button" data-pop-close>{{ __('ftdsk.gallery.slideshow.close') }}</button>
    </div>
    {{ $slot }}
</div>
