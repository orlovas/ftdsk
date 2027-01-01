{{--
    Albumo langas „Bendrinti“: nuoroda, tekstas klientui, prieiga, PIN, el. pašto klausimas. Saugo public/js/share-window.js
    (JSON į tuos pačius maršrutus kaip formos); be JS mygtukas veda į prieigos puslapį. Slaptažodžių reikšmių čia nėra.
--}}
<x-pop id="share" class="pop--share" :heading="__('ftdsk.share_window.title')" end>
    <div class="share" data-share data-may-enter="{{ $mayEnter ? '1' : '0' }}" data-failed="{{ __('ftdsk.share_window.failed') }}"
        data-expired="{{ __('ftdsk.share_window.expired') }}" data-saved="{{ __('ftdsk.share_window.saved') }}"
        data-copied="{{ __('ftdsk.share.copying.copied') }}" data-manual="{{ __('ftdsk.share.copying.copy_manually') }}">
        <div class="share__part">
            <p class="share__title" aria-hidden="true">{{ __('ftdsk.share_window.title') }}</p>
            <p class="muted" data-share-state>{{ $shareState }}</p>
            @if ($needsEmail)
                <a class="link" href="{{ route('app.albums') }}">{{ __('ftdsk.share.add_email') }}</a>
            @endif
            @if ($shareUrl !== null)
                <div class="share__link">
                    <input class="field" id="share-window-url" type="text" readonly value="{{ $shareUrl }}" aria-label="{{ __('ftdsk.share.link') }}">
                    <button class="button" type="button" data-share-copy="share-window-url">{{ __('ftdsk.share_window.copy') }}</button>
                </div>
                <button class="button share__send" type="button" data-album-send data-pop-close>{{ __('ftdsk.albums.screen.send') }}</button>
            @endif
            <div class="share__row" data-share-client @if ($clientText === null) hidden @endif>
                <button class="ghost" type="button" data-share-copy="share-window-message"><x-icon name="copy" />{{ __('ftdsk.share.copy_text') }}</button>
                @if ($mayEnter && $shareUrl !== null)
                    <a class="ghost" data-share-guest @if ($clientText !== null) href="{{ $shareUrl }}" @endif target="_blank" rel="noopener"><x-icon name="eye" />{{ __('ftdsk.share_window.as_guest') }}</a>
                @endif
            </div>
            <textarea class="field stack__field stack__field--text" id="share-window-message" rows="5" readonly hidden aria-label="{{ __('ftdsk.share.client_text') }}">{{ $clientText }}</textarea>
            <p class="share__said" role="status" data-share-said></p>
        </div>

        <form class="share__part" method="post" action="{{ route('app.albums.access.update', ['album' => $album->id]) }}" novalidate data-share-form="access">
            @csrf
            <fieldset class="share__modes">
                <legend class="share__label">{{ __('ftdsk.share_window.who') }}</legend>
                @foreach ([\App\Enums\AccessMode::Open, \App\Enums\AccessMode::Password, \App\Enums\AccessMode::Temporary, \App\Enums\AccessMode::Closed] as $case)
                    <label class="share__mode"><input type="radio" name="mode" value="{{ $case->value }}" data-label="{{ $case->label() }}" @checked($mode === $case)><span>{{ match ($case) {
                        \App\Enums\AccessMode::Password => __('ftdsk.share_window.password'),
                        \App\Enums\AccessMode::Temporary => __('ftdsk.share_window.temporary'),
                        default => $case->label(),
                    } }}</span></label>
                @endforeach
            </fieldset>
            @foreach (\App\Enums\AccessMode::cases() as $case)
                <p class="muted" data-share-for="{{ $case->value }}" @if ($mode !== $case) hidden @endif>{{ __('ftdsk.access.hint.'.$case->value) }}</p>
            @endforeach
            {{-- „Atvira“ ar „Uždaryta“, pasirinkta klaviatūra: paspaudus pele saugoma iš karto. --}}
            <button class="button" type="submit" data-share-apply hidden>{{ __('ftdsk.access.save') }}</button>
            <p data-share-access-state @if ($accessState === null) hidden @endif>{{ $accessState }}</p>
            @foreach (['password' => ['password', $hasPassword, __('ftdsk.access.password')], 'temporary' => ['temporary_password', $hasTemporary, __('ftdsk.access.temporary_password')]] as $of => [$name, $isSet, $label])
                <div class="share__secret" data-share-for="{{ $of }}" @if ($mode->value !== $of) hidden @endif>
                    <label class="share__label" for="share-{{ $name }}">{{ $label }}</label>
                    <p class="muted" data-share-kept="{{ $of }}" @if (! $isSet) hidden @endif>{{ __('ftdsk.access.kept') }}</p>
                    <input class="field" id="share-{{ $name }}" name="{{ $name }}" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="share-error-{{ $name }}">
                    <p class="error" role="alert" id="share-error-{{ $name }}" data-share-error="{{ $name }}" hidden></p>
                    @if ($of === 'temporary')
                        <label class="share__label" for="share-days">{{ __('ftdsk.access.days') }}</label>
                        <input class="field field--days" id="share-days" name="temporary_days" type="number" inputmode="numeric" min="1" max="{{ $maxDays }}" value="{{ $days }}" aria-describedby="share-error-temporary_days">
                        <p class="error" role="alert" id="share-error-temporary_days" data-share-error="temporary_days" hidden></p>
                    @endif
                    <button class="button" type="submit">{{ __('ftdsk.access.save') }}</button>
                </div>
            @endforeach
            <p class="error" role="alert" data-share-error="form" hidden></p>
        </form>

        <form class="share__part" method="post" action="{{ route('app.albums.access.pin', ['album' => $album->id]) }}" novalidate data-share-form="pin">
            @csrf
            <input type="hidden" name="action" value="save">
            <div class="share__row">
                <label class="share__label" for="share-pin">{{ __('pin.title') }}</label>
                <input class="field share__pin" id="share-pin" name="pin" type="text" inputmode="numeric" maxlength="{{ $pinDigits }}" autocomplete="off" value="{{ $album->download_pin_encrypted }}" aria-describedby="share-error-pin">
                <label class="share__switch"><input class="switch" type="checkbox" role="switch" data-share-pin-switch aria-label="{{ __('pin.title') }}" @checked($album->download_pin_encrypted !== null)></label>
            </div>
            <button class="button" type="submit" data-share-pin-save hidden>{{ __('ftdsk.access.save') }}</button>
            <p class="error" role="alert" id="share-error-pin" data-share-error="pin" hidden></p>
            <p class="error" role="alert" data-share-error="form" hidden></p>
        </form>

        <form class="share__part" method="post" action="{{ route('app.albums.guests.ask', ['album' => $album->id]) }}" data-share-form="ask">
            @csrf
            <label class="share__label" for="share-ask">{{ __('ftdsk.share_window.ask') }}</label>
            <select class="field" id="share-ask" name="ask">
                @foreach (\App\Enums\GuestEmailAsk::offered() as $case)
                    <option value="{{ $case->value }}" @selected($album->guest_email_ask === $case)>{{ __('guests.ask.'.$case->value) }}</option>
                @endforeach
            </select>
            <p class="error" role="alert" data-share-error="form" hidden></p>
        </form>

        <a class="link share__all" href="{{ route('app.albums.access', ['album' => $album->id]) }}">{{ __('ftdsk.share_window.all') }}</a>
    </div>
</x-pop>
