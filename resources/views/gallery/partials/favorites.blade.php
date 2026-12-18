{{-- Svečio el. pašto langas ir širdelių konfigūracija (docs/favorites.md). --}}
<dialog class="dialog" id="favorites-dialog" aria-labelledby="favorites-dialog-title">
    <form class="dialog__body" id="favorites-form" method="post" action="{{ $favorites['urls']['guest'] }}">
        @csrf
        <h2 class="title" id="favorites-dialog-title">{{ __('guests.gallery.email_title') }}</h2>
        <p class="muted" id="favorites-dialog-lead">{{ __('guests.gallery.email_lead') }}</p>
        <div class="stack stack--tight favorites-dialog__field">
            <label class="label" for="favorites-email-input">{{ __('guests.gallery.email_label') }}</label>
            <input class="field stack__field" id="favorites-email-input" type="email" name="email" required maxlength="254" autocomplete="email" inputmode="email">
        </div>
        <p class="error" id="favorites-dialog-error" role="alert" hidden></p>
        <div class="actions">
            <button class="button" type="submit">{{ __('guests.gallery.save') }}</button>
            <button class="link link--button" type="button" id="favorites-dialog-cancel" value="cancel">{{ __('guests.gallery.cancel') }}</button>
        </div>
    </form>
</dialog>
@php
    $favoritesConfig = $favorites + [
        'texts' => __('guests.gallery'),
        'page' => $page,
    ];
@endphp
<script type="application/json" id="favorites-config">@json($favoritesConfig)</script>
<script src="{{ asset('js/favorites.js') }}" defer></script>
