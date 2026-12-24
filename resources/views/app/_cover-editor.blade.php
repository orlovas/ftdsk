{{-- Viršelio kadro redaktorius (public/js/cover.js). Paslėptas, kol jo neparodo scenarijus: be jo lieka nuotraukų
     pasirinkimas žemiau. Laukus su kadrais scenarijus įrašo į [data-fields]. --}}
<section class="cover-editor" data-cover-editor="{{ json_encode($editor) }}" data-on="phone" hidden>
    <div class="cover-editor__tabs">
        @foreach (['phone', 'desktop'] as $screen)
            <button type="button" data-tab="{{ $screen }}" aria-pressed="{{ $screen === 'phone' ? 'true' : 'false' }}">{{ __('ftdsk.cover.editor.'.$screen) }}</button>
        @endforeach
    </div>

    <div class="cover-editor__stage">
        @foreach (['phone', 'desktop'] as $screen)
            <div class="cover-editor__screen cover-editor__screen--{{ $screen }}">
                <h2 class="cover-editor__name">{{ __('ftdsk.cover.editor.'.$screen) }}</h2>
                <div class="cover-editor__frame cover-editor__frame--{{ $screen }}" data-frame="{{ $screen }}" data-for="{{ __('ftdsk.cover.editor.for_'.$screen) }}"
                     tabindex="0" role="group" aria-label="{{ __('ftdsk.cover.editor.frame', ['screen' => __('ftdsk.cover.editor.'.$screen)]) }}">
                    <img alt="" draggable="false">
                    {{-- Užrašas – tik telefone: kompiuteryje svečias pavadinimą mato po viršeliu. --}}
                    @if ($screen === 'phone')
                        <div class="cover-editor__caption" aria-hidden="true">
                            <p class="cover-editor__title display-font">{{ $album->title }}</p>
                            <p class="cover-editor__facts">{{ $album->shot_on === null ? '' : $album->shot_on->format('Y-m-d').' · ' }}{{ trans_choice('ftdsk.gallery.count', $tiles->count(), ['count' => \Illuminate\Support\Number::format($tiles->count())]) }}</p>
                        </div>
                        <span class="cover-editor__down" aria-hidden="true">{{ __('ftdsk.gallery.to_photos') }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <form class="cover-editor__controls" method="post" action="{{ route('app.albums.cover.update', ['album' => $album->id]) }}">
        @csrf
        <span data-fields></span>
        <div class="cover-editor__row">
            <strong data-target></strong>
            <fieldset class="cover-editor__mode cover-editor__row" data-mode>
                <label><input type="radio" name="cover_view" value="whole">{{ __('ftdsk.cover.editor.whole') }}</label>
                <label><input type="radio" name="cover_view" value="fill">{{ __('ftdsk.cover.editor.fill') }}</label>
            </fieldset>
            <label class="cover-editor__zoom" data-zoom>
                <span class="muted small">{{ __('ftdsk.cover.editor.zoom') }}</span>
                <input type="range" min="1" max="{{ config('ftdsk.cover.max_zoom') }}" step="0.01">
            </label>
        </div>
        <p class="muted small" data-hint data-fill="{{ __('ftdsk.cover.editor.hint_fill') }}" data-whole="{{ __('ftdsk.cover.editor.hint_whole') }}"></p>
        <p class="muted small">{{ __('ftdsk.cover.editor.approx') }}</p>
        {{-- Nuotrauka pasirenkama tam langui, kuris dabar taisomas. --}}
        <div class="cover-editor__strip" role="group" aria-label="{{ __('ftdsk.cover.link') }}">
            @foreach ($tiles as $tile)
                <button class="pick" type="button" data-photo="{{ $tile['id'] }}" aria-pressed="false" aria-label="{{ __('ftdsk.gallery.photo', ['number' => $loop->iteration]) }}">
                    <img src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="" loading="lazy" draggable="false">
                </button>
            @endforeach
        </div>
        <div class="cover-editor__row">
            <button class="button" type="submit">{{ __('ftdsk.cover.editor.save') }}</button>
            <button class="link link--button" type="button" data-clear>{{ __('ftdsk.cover.editor.clear') }}</button>
        </div>
    </form>
</section>
<script src="{{ asset('js/cover.js') }}" defer></script>
