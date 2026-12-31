<script src="{{ asset('js/menu.js') }}"></script>
<script src="{{ asset('js/popover.js') }}?v={{ filemtime(public_path('js/popover.js')) }}" defer></script>
<button class="button button--outline bar__toggle" type="button" aria-expanded="false" aria-controls="bar-links" data-menu-toggle
    data-open="{{ __('ftdsk.nav.menu') }}" data-close="{{ __('ftdsk.nav.close') }}">{{ __('ftdsk.nav.menu') }}</button>
<div class="bar__links" id="bar-links">
    <a class="link" href="{{ route('app.albums') }}" @if (request()->routeIs('app.albums', 'app.albums.photos')) aria-current="page" @endif>{{ __('ftdsk.nav.albums') }}</a>
    <a class="link" href="{{ route('app.trash') }}" @if (request()->routeIs('app.trash')) aria-current="page" @endif>{{ __('ftdsk.nav.trash') }}</a>
    <a class="link" href="{{ route('app.lightroom') }}" @if (request()->routeIs('app.lightroom*')) aria-current="page" @endif>{{ __('lightroom.title') }}</a>
    <a class="link" href="{{ route('app.devices') }}" @if (request()->routeIs('app.devices')) aria-current="page" @endif>{{ __('ftdsk.nav.devices') }}</a>
    @if (config('ftdsk.billing.enabled'))
        <a class="link" href="{{ route('app.billing') }}" @if (request()->routeIs('app.billing', 'app.billing.return')) aria-current="page" @endif>{{ __('ftdsk.nav.billing') }}</a>
    @endif
    <a class="link" href="{{ route('app.profile') }}" @if (request()->routeIs('app.profile')) aria-current="page" @endif>{{ __('ftdsk.nav.profile') }}</a>
</div>
