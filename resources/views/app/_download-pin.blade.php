{{-- PIN atsisiuntimui (D-446…D-449). „Išsaugoti“ – pirmas mygtukas: Enter laukelyje neturi parinkti atsitiktinio PIN. --}}
<section class="form__section" aria-labelledby="pin">
    <h2 class="form__heading" id="pin">{{ __('pin.title') }}</h2>
    @if (session('pin_saved'))
        <p role="status">{{ __('pin.saved') }}</p>
    @endif
    <p>{{ $album->download_pin_encrypted === null ? __('pin.off') : __('pin.on', ['pin' => $album->download_pin_encrypted]) }}</p>
    <p class="muted small" id="pin-hint">{{ __('pin.hint') }}</p>
    <form class="stack" method="post" action="{{ route('app.albums.access.pin', ['album' => $album->id]) }}" novalidate>
        @csrf
        <div class="stack stack--tight">
            <label class="label" for="download-pin">{{ __('pin.label', ['digits' => $pinDigits]) }}</label>
            <input class="field field--days" id="download-pin" name="pin" type="text" inputmode="numeric" maxlength="{{ $pinDigits }}" autocomplete="off" aria-describedby="pin-hint" value="{{ $album->download_pin_encrypted }}">
            @foreach (['pin', 'action'] as $field)
                @error($field)
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            @endforeach
        </div>
        {{-- Po klaidos lieka tai, ką žmogus ką tik pažymėjo, ne išsaugota reikšmė. --}}
        @php
            $singlesFree = $errors->has('pin') ? old('pin_singles_free') === '1' : $album->pin_singles_free;
            $webFree = $errors->has('pin') ? old('pin_web_free') === '1' : $album->pin_web_free;
        @endphp
        <details{{ $singlesFree || $webFree ? ' open' : '' }}>
            <summary class="link">{{ __('pin.more') }}</summary>
            <label class="choice__label form__choice"><input type="checkbox" name="pin_singles_free" value="1" @checked($singlesFree)> {{ __('pin.singles_free') }}</label>
            <label class="choice__label form__choice"><input type="checkbox" name="pin_web_free" value="1" @checked($webFree)> {{ __('pin.web_free') }}</label>
        </details>
        <div class="actions form__actions">
            <button class="button button--outline" type="submit" name="action" value="save">{{ __('pin.save') }}</button>
            <button class="link link--button" type="submit" name="action" value="random">{{ __('pin.random') }}</button>
            @if ($album->download_pin_encrypted !== null)
                <button class="link link--button" type="submit" name="action" value="off">{{ __('pin.turn_off') }}</button>
            @endif
        </div>
    </form>
</section>
