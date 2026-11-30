{{-- Galerijos adresas ir tekstas klientui (D-074, D-122). Turinį užpildo public/js/share.js iš GalleryShare duomenų. --}}
<div class="stack" id="share" hidden>
    {{-- Būsena pirma: ar nuorodą jau galima siųsti, matyti prieš ją kopijuojant. --}}
    <p id="share-state" role="status"></p>
    {{-- Naujame skirtuke: išėjus iš šio puslapio įkėlimas nutrūktų. --}}
    <a class="link" id="share-email" href="{{ route('app.albums') }}" target="_blank" rel="noopener" hidden>{{ __('ftdsk.share.add_email') }}</a>

    <div class="stack stack--tight" id="share-link">
        <label class="label" for="share-url">{{ __('ftdsk.share.link') }}</label>
        <input class="field stack__field" id="share-url" type="text" readonly>
        <div class="actions">
            <button class="button" type="button" data-copy="share-url">{{ __('ftdsk.share.copy_link') }}</button>
            <span class="muted" role="status" data-copied="share-url"></span>
        </div>
    </div>

    <div class="stack stack--tight" id="share-client" hidden>
        <label class="label" for="share-message">{{ __('ftdsk.share.client_text') }}</label>
        <textarea class="field stack__field stack__field--text" id="share-message" rows="8" readonly></textarea>
        <div class="actions">
            <button class="link link--button" type="button" data-copy="share-message">{{ __('ftdsk.share.copy_text') }}</button>
            <span class="muted" role="status" data-copied="share-message"></span>
        </div>
    </div>
</div>
