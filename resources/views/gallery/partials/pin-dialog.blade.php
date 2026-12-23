{{-- Atsisiuntimo PIN langas virš nuotraukos ar galerijos (pin.js, docs/favorites.md). Be JavaScript nuorodos veda į gallery.pin. --}}
@php
    $pinConfig = Illuminate\Support\Arr::only($pin, ['url', 'email']) + ['digits' => (int) config('ftdsk.download_pin.digits')] + ['texts' => [
        'title' => __('ftdsk.gallery.pin.title'),
        'both_title' => __('ftdsk.gallery.pin.both_title'),
        'ready_title' => __('ftdsk.gallery.pin.ready_title'),
        'lead' => __('ftdsk.gallery.pin.lead'),
        'email_lead' => __('guests.gallery.download_email_lead'),
        'photo' => $photoNumber === null ? '' : __('ftdsk.gallery.pin.ready_photo', ['number' => \Illuminate\Support\Number::format($photoNumber)]),
        'still_open' => __('ftdsk.gallery.pin.still_open'),
        'download' => __('ftdsk.gallery.pin.download'),
        'saving' => __('ftdsk.gallery.saving'),
        'ready_save' => __('ftdsk.gallery.pin.ready_save'),
        'close' => __('ftdsk.gallery.pin.close'),
        'cancel' => __('guests.gallery.cancel'),
        'checking' => __('ftdsk.gallery.pin.checking'),
        'failed' => __('ftdsk.gallery.pin.failed'),
        'expired' => __('ftdsk.gallery.pin.expired'),
        'reload' => __('guests.gallery.reload'),
    ]];
@endphp
<dialog class="dialog dialog--pin" id="pin-dialog" aria-labelledby="pin-title">
    <form class="dialog__body" id="pin-form" method="post" action="{{ $pin['url'] }}">
        @csrf
        <h2 class="dialog__title display-font" id="pin-title" tabindex="-1">{{ __('ftdsk.gallery.pin.title') }}</h2>
        <p class="muted" id="pin-lead">{{ __('ftdsk.gallery.pin.lead') }}</p>
        <div class="dialog__field" id="pin-code">
            <label class="label" for="pin-input">{{ __('ftdsk.gallery.pin.label') }}</label>
            <input class="field field--pin" id="pin-input" name="pin" type="text" inputmode="numeric" required autocomplete="off" aria-describedby="pin-error">
        </div>
        <p class="error" id="pin-error" role="alert" hidden></p>
        <div class="dialog__field" id="pin-email" hidden>
            <label class="label" for="pin-email-input">{{ __('guests.gallery.email_label') }}</label>
            <input class="field field--email" id="pin-email-input" type="email" maxlength="254" required disabled autocomplete="email" inputmode="email" aria-describedby="pin-email-error pin-email-note">
            @include('gallery.partials.email-note', ['id' => 'pin-email-note'])
        </div>
        <p class="error" id="pin-email-error" role="alert" hidden></p>
        <p class="muted" id="pin-note" hidden></p>
        <p class="visually-hidden" id="pin-status" role="status"></p>
        <div class="actions">
            <button class="button" type="submit" id="pin-primary">{{ __('ftdsk.gallery.pin.download') }}</button>
            <button class="link link--button" type="button" id="pin-secondary">{{ __('guests.gallery.cancel') }}</button>
        </div>
        @if ($pin['web_zip'] !== null)
            <a class="link" id="pin-web" href="{{ $pin['web_zip'] }}" rel="nofollow">{{ __('ftdsk.gallery.pin.web') }}</a>
        @endif
    </form>
</dialog>
<script type="application/json" id="pin-config">@json($pinConfig)</script>
<script src="{{ asset('js/pin.js') }}" defer></script>
