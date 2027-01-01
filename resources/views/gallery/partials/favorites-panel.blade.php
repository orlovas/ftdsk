{{-- Svečio atrankos juosta ekrano apačioje (docs/favorites.md). Kada ji matoma, sprendžia favorites.js: klasė has-picks ant <html>.
     Kol juostos nėra, čia, virš nuotraukų, lieka tik pranešimai. --}}
<div class="picks" id="favorites-panel">
    @include('gallery.partials.favorites-bar')
    <div class="picks__row" id="favorites-row" hidden>
        <span class="picks__progress" id="favorites-progress" hidden></span>
        <span class="favorites__counter" id="favorites-counter"></span>
        <button class="link link--button" type="button" id="favorites-filter" hidden></button>
        @if (($zip ?? null) !== null && ! isset($favorites['demo']))
            <button class="button button--outline picks__submit" type="button" id="favorites-download" data-selection-open data-selection-scope="favorites" hidden>{{ __('guests.gallery.download') }}</button>
        @endif
        <button class="button button--outline picks__submit" type="button" id="favorites-submit" hidden>{{ __('guests.gallery.submit') }}</button>
    </div>
    <div class="picks__row picks__row--done" id="favorites-done" hidden>
        <svg class="picks__check" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12.5l5.5 5.5L20 7"/></svg>
        <p class="favorites__submitted" tabindex="-1" id="favorites-submitted" role="status" hidden>{{ __('guests.gallery.submitted') }}</p>
        @if (($zip ?? null) !== null && ! isset($favorites['demo']))
            <button class="button button--outline picks__submit" type="button" id="favorites-download-done" data-selection-open data-selection-scope="favorites" hidden>{{ __('guests.gallery.download') }}</button>
        @endif
    </div>
</div>
