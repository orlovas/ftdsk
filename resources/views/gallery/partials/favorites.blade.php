{{-- Svečio el. pašto langas ir širdelių konfigūracija (docs/favorites.md). --}}
<dialog class="dialog" id="favorites-dialog" aria-labelledby="favorites-dialog-title">
    <form class="dialog__body" id="favorites-form" method="post" action="{{ $favorites['urls']['guest'] }}">
        @csrf
        <h2 class="dialog__title display-font" id="favorites-dialog-title">{{ __('guests.gallery.email_title') }}</h2>
        <p class="muted" id="favorites-dialog-lead">{{ __('guests.gallery.email_lead') }}</p>
        <div class="stack stack--tight stack__field">
            <label class="label" for="favorites-email-input">{{ __('guests.gallery.email_label') }}</label>
            <input class="field stack__field" id="favorites-email-input" type="email" name="email" required maxlength="254" autocomplete="email" inputmode="email" aria-describedby="favorites-email-note">
        </div>
        @include('gallery.partials.email-note', ['id' => 'favorites-email-note'])
        <p class="error" id="favorites-dialog-error" role="alert" hidden></p>
        <div class="actions">
            <button class="button" type="submit">{{ __('guests.gallery.save') }}</button>
            <button class="link link--button" type="button" id="favorites-dialog-cancel" value="cancel">{{ __('guests.gallery.cancel') }}</button>
        </div>
    </form>
</dialog>
@if ($page === 'grid')
<dialog class="dialog" id="favorites-submit-dialog" aria-labelledby="favorites-submit-title" aria-describedby="favorites-submit-lead">
    <form class="dialog__body" id="favorites-submit-form" method="post" action="{{ $favorites['urls']['submit'] }}">
        @csrf
        <h2 class="dialog__title display-font" id="favorites-submit-title">{{ __('guests.gallery.submit_title') }}</h2>
        <p class="muted" id="favorites-submit-lead"></p>
        <div class="actions">
            <button class="button" type="submit" id="favorites-submit-confirm">{{ __('guests.gallery.submit_confirm') }}</button>
            <button class="link link--button" type="button" id="favorites-submit-cancel" value="cancel">{{ __('guests.gallery.cancel') }}</button>
        </div>
    </form>
</dialog>
@endif
@php
    $favoritesConfig = $favorites + [
        'texts' => __('guests.gallery'),
        'page' => $page,
        'afterEmail' => in_array($page, ['grid', 'empty'], true) && is_string(session('guest_email_required')) ? session('guest_email_required') : null,
    ];
@endphp
<script type="application/json" id="favorites-config">@json($favoritesConfig)</script>
<script src="{{ asset('js/favorites.js') }}" defer></script>
