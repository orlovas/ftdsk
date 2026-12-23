<a class="link" href="{{ route('app.albums') }}" @if (request()->routeIs('app.albums', 'app.albums.photos')) aria-current="page" @endif>{{ __('ftdsk.nav.albums') }}</a>
<a class="link" href="{{ route('app.trash') }}" @if (request()->routeIs('app.trash')) aria-current="page" @endif>{{ __('ftdsk.nav.trash') }}</a>
<a class="link" href="{{ route('app.lightroom') }}" @if (request()->routeIs('app.lightroom*')) aria-current="page" @endif>{{ __('lightroom.title') }}</a>
<a class="link" href="{{ route('app.devices') }}" @if (request()->routeIs('app.devices')) aria-current="page" @endif>{{ __('ftdsk.nav.devices') }}</a>
<a class="link" href="{{ route('app.profile') }}" @if (request()->routeIs('app.profile')) aria-current="page" @endif>{{ __('ftdsk.nav.profile') }}</a>
