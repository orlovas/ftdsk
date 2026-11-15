<a class="link" href="{{ route('app.albums') }}" @if (request()->routeIs('app.albums')) aria-current="page" @endif>{{ __('ftdsk.nav.albums') }}</a>
<a class="link" href="{{ route('app.devices') }}" @if (request()->routeIs('app.devices')) aria-current="page" @endif>{{ __('ftdsk.nav.devices') }}</a>
