@section('bar-class', 'bar--cabinet')
<script src="{{ asset('js/menu.js') }}?v={{ filemtime(public_path('js/menu.js')) }}"></script>
<script src="{{ asset('js/popover.js') }}?v={{ filemtime(public_path('js/popover.js')) }}" defer></script>
<div class="bar__crumbs">
    <a class="ghost bar__crumb" href="{{ route('app.albums') }}" @if (request()->routeIs('app.albums')) aria-current="page" @endif>{{ __('ftdsk.nav.albums') }}</a>
    @if ($navAlbum)
        <span class="bar__slash" aria-hidden="true">/</span>
    @endif
    @if ($navAlbum && $navAlbums === [])
        <a class="ghost bar__album" href="{{ \App\Support\AlbumHome::url($navAlbum) }}"><span class="bar__title">{{ $navAlbum->title }}</span></a>
    @elseif ($navAlbum)
        <a class="ghost bar__album" href="{{ route('app.albums') }}" data-pop-open="album-picker" aria-haspopup="dialog" aria-expanded="false"><span class="bar__title">{{ $navAlbum->title }}</span><x-icon name="down" /></a>
        <x-pop id="album-picker" class="pop--albums" :heading="__('ftdsk.nav.pick_album')">
            <label class="picker__search"><x-icon name="search" /><input type="search" data-album-search data-pop-focus autocomplete="off" aria-label="{{ __('ftdsk.nav.find_album') }}" placeholder="{{ __('ftdsk.nav.find_album') }}"></label>
            <div class="picker__list">
                @foreach ($navAlbums as $item)
                    <a class="picker__row" href="{{ $item['url'] }}" data-album-row="{{ $item['title'] }}" @if ($item['id'] === $navAlbum->id) aria-current="true" @endif>
                        @if ($item['cover'] !== null)
                            <img class="picker__cover" src="{{ $item['cover'] }}" alt="" loading="lazy">
                        @else
                            <span class="picker__cover" aria-hidden="true"></span>
                        @endif
                        <span class="picker__text"><span class="picker__name">{{ $item['title'] }}</span><span class="picker__state">{{ $item['state'] }}</span></span>
                        <x-icon name="check" class="pop__check" />
                    </a>
                @endforeach
                <p class="picker__none" data-album-none hidden>{{ __('ftdsk.nav.no_album') }}</p>
            </div>
        </x-pop>
        <script src="{{ asset('js/album-picker.js') }}?v={{ filemtime(public_path('js/album-picker.js')) }}" defer></script>
    @endif
</div>
<button class="bar__account" type="button" data-pop-open="account-menu" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('ftdsk.nav.account') }}"><span class="bar__initials" aria-hidden="true">@if ($navInitials !== ''){{ $navInitials }}@else<x-icon name="user" />@endif</span></button>
<x-pop id="account-menu" class="bar__menu" :heading="__('ftdsk.nav.account')" menu end>
    <a class="ghost" role="menuitem" href="{{ route('app.profile') }}" @if (request()->routeIs('app.profile')) aria-current="page" @endif><x-icon name="user" />{{ __('ftdsk.nav.profile') }}</a>
    @if (config('ftdsk.billing.enabled'))
        <a class="ghost" role="menuitem" href="{{ route('app.billing') }}" @if (request()->routeIs('app.billing', 'app.billing.return')) aria-current="page" @endif><x-icon name="card" />{{ __('ftdsk.nav.billing') }}@if ($navPlus)<span class="pop__hint">{{ __('ftdsk.brand') }}+</span>@endif</a>
    @endif
    <a class="ghost" role="menuitem" href="{{ route('app.lightroom') }}" @if (request()->routeIs('app.lightroom*')) aria-current="page" @endif><x-icon name="image" />{{ __('lightroom.title') }}</a>
    <a class="ghost" role="menuitem" href="{{ route('app.devices') }}" @if (request()->routeIs('app.devices')) aria-current="page" @endif><x-icon name="device" />{{ __('ftdsk.nav.devices') }}</a>
    <a class="ghost" role="menuitem" href="{{ route('app.trash') }}" @if (request()->routeIs('app.trash')) aria-current="page" @endif><x-icon name="trash" />{{ __('ftdsk.nav.trash') }}</a>
    <div class="pop__sep" role="separator"></div>
    <button class="ghost" type="button" role="menuitemcheckbox" aria-checked="false" data-theme-toggle hidden><x-icon name="moon" />{{ __('ftdsk.nav.dark') }}<x-icon name="check" class="pop__check" /></button>
    @if ($navCanSignOut)
        <div class="pop__sep" role="separator"></div>
        <form method="POST" action="{{ route('app.devices.revoke', ['device' => $navDevice->id]) }}">
            @csrf
            <button class="ghost" type="submit" role="menuitem"><x-icon name="out" />{{ __('ftdsk.nav.sign_out') }}</button>
        </form>
    @endif
</x-pop>
