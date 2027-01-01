@extends('layouts.app')

@section('title', $album->title)
@section('page-class', 'page--album')
{{-- Be viewport-fit=cover telefono env(safe-area-inset-*) visada 0 ir apatinė juosta atsidurtų po brūkšneliu. --}}
@section('viewport', 'width=device-width, initial-scale=1, viewport-fit=cover')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/album.css') }}?v={{ filemtime(public_path('css/album.css')) }}">
    <script src="{{ asset('js/album.js') }}?v={{ filemtime(public_path('js/album.js')) }}"></script>
    <script src="{{ asset('js/album-select.js') }}?v={{ filemtime(public_path('js/album-select.js')) }}" defer></script>
    <script src="{{ asset('js/album-viewer.js') }}?v={{ filemtime(public_path('js/album-viewer.js')) }}" defer></script>
    <script src="{{ asset('js/share-window.js') }}?v={{ filemtime(public_path('js/share-window.js')) }}" defer></script>
@endpush

@section('nav')
    @include('app._nav')
@endsection

@section('content')
    <div class="album__head">
        <div class="album__narrow album__top">
            <a class="link album__back" href="{{ route('app.albums') }}">{{ __('ftdsk.albums.screen.back') }}</a>
            <button class="link link--button" type="button" data-album-js data-album-sheet-open>{{ __('ftdsk.albums.screen.settings') }}</button>
        </div>
        <div class="album__name">
            <h1 class="album__title display-font">{{ $album->title }}</h1>
            <p class="muted small" data-share-head>{{ $date }} · <span class="album__narrow">{{ $access }} · </span><span data-share-status>{{ $status }}</span></p>
            {{-- Būsena prašo el. pašto – čia pat ir kur jį nurodyti (kaip įkėlimo ekrane). --}}
            @if ($needsEmail)
                <a class="link small" href="{{ route('app.albums') }}">{{ __('ftdsk.share.add_email') }}</a>
            @endif
        </div>
        {{-- Užblokuotoje galerijoje veiksmų nėra – be tuščio bloko ir jo tarpo. --}}
        @if ($uploadUrl !== null)
        <div class="album__actions">
            @if ($guestUrl !== null)
                <a class="link album__wide" data-share-open href="{{ $guestUrl }}" target="_blank" rel="noopener">{{ __('ftdsk.albums.screen.open_guest') }}</a>
            @endif
            <a class="button button--outline" href="{{ $uploadUrl }}">
                <span class="album__wide">{{ __('ftdsk.albums.screen.add') }}</span>
                <span class="album__narrow">{{ __('ftdsk.albums.screen.add_short') }}</span>
            </a>
            {{-- Kompiuteryje – paskutinis (dešinėje), telefone pirmas (album.css). Be JS – nuoroda į prieigos puslapį. --}}
            <a @class(['button', 'album__share', 'button--outline' => $album->published_at === null]) href="{{ route('app.albums.access', ['album' => $album->id]) }}" data-pop-open="share" aria-haspopup="dialog" aria-expanded="false"><x-icon name="share" />{{ __('ftdsk.albums.screen.share') }}</a>
            @if ($shareUrl !== null)
                <input type="hidden" id="album-url" value="{{ $shareUrl }}">
            @endif
        </div>
        @include('app._share-window')
        @endif
    </div>
    @if ($blocked !== null)
        <p class="error prewrap album__blocked" role="status">{{ $blocked }}</p>
    @endif

    <div class="album__body">
        <nav class="album__sections" aria-label="{{ __('ftdsk.gallery.sections') }}, {{ __('ftdsk.albums.screen.guests') }}">
            <h2 class="label album__wide">{{ __('ftdsk.gallery.sections') }}</h2>
            <a class="album__section" href="{{ route('app.albums.photos', ['album' => $album->id]) }}" @if ($current === null && $guest === null) aria-current="page" @endif>
                <span>{{ __('ftdsk.albums.screen.all') }}</span> <span class="muted small" data-album-number="total">{{ $total }}</span>
            </a>
            @foreach ($sections as $section)
                <a class="album__section" href="{{ route('app.albums.photos', ['album' => $album->id, 'section' => $section['name']]) }}" data-album-drop="{{ $section['name'] }}" @if ($section['current']) aria-current="page" @endif>
                    <span>{{ $section['name'] === '' ? __('ftdsk.albums.screen.no_section') : $section['name'] }}</span> <span class="muted small" data-album-number="section:{{ $section['name'] }}">{{ $section['count'] }}</span>
                </a>
            @endforeach
            @if ($sections !== [])
                <a class="link small album__wide album__order" href="{{ route('app.albums.order', ['album' => $album->id]) }}">{{ __('ftdsk.albums.order.sections') }}</a>
            @endif

            <h2 class="label album__wide album__guests">{{ __('ftdsk.albums.screen.guests') }}</h2>
            @forelse ($guests as $person)
                <a class="album__section album__guest" href="{{ route('app.albums.photos', ['album' => $album->id, 'guest' => $person['id']]) }}" @if ($person['current']) aria-current="page" @endif>
                    <span class="album__email">{{ $person['email'] }}</span>
                    <span class="muted small"><span data-album-number="guest:{{ $person['id'] }}">{{ $person['count'] }}</span>@if ($person['limit'] !== null) / {{ $person['limit'] }}@endif</span>
                    <span class="muted small album__wide album__state">{{ $person['submitted'] === null ? __('ftdsk.albums.screen.choosing') : __('guests.submitted', ['when' => $person['submitted']]) }}</span>
                </a>
            @empty
                <p class="muted small album__wide album__none">{{ __('guests.none') }}</p>
            @endforelse
            <a class="link small album__wide album__order" href="{{ route('app.albums.guests', ['album' => $album->id]) }}">{{ __('guests.request.title') }}</a>
        </nav>

        <div class="album__main">
            <div class="album__bar">
            {{-- Pažymėjus juosta uždengia įrankių eilutę: tinklelis nepajuda. --}}
            <div class="album__tools album__selection" data-album-selection data-count="{{ __('ftdsk.albums.screen.selected') }}" hidden>
                <span class="album__heading" data-album-count role="status"></span>
                <div class="album__picked">
                <button class="link link--button" type="button" data-album-move="start">{{ __('ftdsk.albums.order.to_start') }}</button>
                <button class="link link--button" type="button" data-album-move="end">{{ __('ftdsk.albums.order.to_end') }}</button>
                <button class="link link--button album__to-section" type="button" data-album-section-open>{{ __('ftdsk.albums.screen.to_section') }}</button>
                <button class="link link--button" type="button" data-album-cover-set>{{ __('ftdsk.cover.mark') }}</button>
                <button class="link link--button" type="button" data-album-delete>{{ __('ftdsk.albums.screen.delete') }}</button>
                </div>
                <button class="link link--button album__clear" type="button" data-album-clear><span class="album__wide">{{ __('ftdsk.albums.screen.clear') }}</span><span class="album__narrow">{{ __('ftdsk.albums.screen.done') }}</span></button>
            </div>
            @if ($total > 0)
                <div @class(['album__tools', 'album__wide' => $guest === null])>
                    <h2 class="album__heading">{{ $guest !== null ? __('ftdsk.albums.screen.marked_by', ['email' => $guest->email]) : match ($current) { null => __('ftdsk.albums.screen.all_photos'), '' => __('ftdsk.albums.screen.no_section'), default => $current } }}</h2>
                    @if ($picks !== null && $picks['names'] !== '')
                        <button class="link link--button" type="button" data-album-js data-album-copy="album-file-names" data-done="{{ __('ftdsk.albums.screen.names_copied') }}">{{ __('ftdsk.albums.screen.copy_names') }}</button>
                        <details class="album__names" data-album-nojs>
                            <summary class="link">{{ __('guests.files') }}</summary>
                            <p class="small" id="album-file-names">{{ $picks['names'] }}</p>
                        </details>
                    @endif
                    @if ($groups !== [])
                        <div class="album__controls album__wide" data-album-js>
                            {{-- Svečio atrankoje tvarkos keisti nėra ko: rodoma tik jo dalis. --}}
                            @if ($guest === null)
                                <label class="album__control">{{ __('ftdsk.albums.screen.order') }}
                                    <select class="field album__order-mode" data-album-mode>
                                        @foreach ($orderModes as $mode)
                                            <option value="{{ $mode }}" @selected($album->sort_mode === $mode)>{{ __('ftdsk.albums.order.mode.'.$mode) }}</option>
                                        @endforeach
                                    </select></label>
                            @endif
                            <button class="ghost" type="button" data-pop-open="album-view" aria-haspopup="dialog" aria-expanded="false"><x-icon name="grid" />{{ __('ftdsk.albums.screen.view') }}</button>
                            <x-pop id="album-view" :heading="__('ftdsk.albums.screen.view')" end>
                                <div class="pop__body">
                                    <label class="pop__row">{{ __('ftdsk.albums.screen.size') }}
                                        <input type="range" min="{{ $rowMin }}" max="{{ $rowMax }}" value="{{ $row }}" data-album-size></label>
                                    <label class="pop__row">{{ __('guests.files') }}
                                        <input class="switch" type="checkbox" role="switch" data-album-files checked></label>
                                </div>
                            </x-pop>
                        </div>
                    @endif
                </div>
            @endif
            </div>
            <div class="album__scroll">
                @if (session('photos_deleted') !== null)
                    <p role="status">{{ __('ftdsk.albums.photos.deleted', ['count' => session('photos_deleted')]) }}</p>
                @endif
                @foreach ($errors->all() as $message)
                    <p class="error" role="alert">{{ $message }}</p>
                @endforeach

                @if ($total === 0)
                    <p class="muted">{{ __('ftdsk.albums.photos.empty') }}</p>
                @elseif ($groups === [])
                    {{-- Atranka yra, bet rodyti dar nėra ko (ruošiama) arba jau nėra ko (ištrinta). --}}
                    <p class="muted">{{ match (true) {
                        $picks['count'] > 0 => __('ftdsk.albums.screen.processing', ['count' => $picks['count']]),
                        $picks['deleted'] > 0 => __('guests.deleted', ['count' => $picks['deleted']]),
                        default => __('ftdsk.albums.screen.guest_empty'),
                    } }}</p>
                @else
                    <form method="post" action="{{ route('app.albums.photos.delete', ['album' => $album->id]) }}" data-album-grid data-corner="{{ $corner }}" data-guest="{{ $guest?->id }}"
                        data-order-url="{{ route('app.albums.order.update', ['album' => $album->id]) }}" data-move-url="{{ route('app.albums.order.photos', ['album' => $album->id]) }}"
                        data-section-url="{{ route('app.albums.photos.section', ['album' => $album->id]) }}" data-section-undo-url="{{ route('app.albums.photos.section.undo', ['album' => $album->id]) }}" data-moved="{{ __('ftdsk.albums.screen.moved') }}" data-already="{{ __('ftdsk.albums.screen.already_there') }}"
                        data-cover-url="{{ route('app.albums.cover.update', ['album' => $album->id]) }}" data-cover-changed="{{ __('ftdsk.albums.screen.cover_changed') }}"
                        data-restore-url="{{ route('app.albums.trash.restore', ['album' => $album->id]) }}" data-undo="{{ $undoSeconds }}" data-failed="{{ __('guests.failed') }}"
                        data-deleted="{{ __('ftdsk.albums.photos.deleted') }}" data-restore="{{ __('ftdsk.albums.trash.restore') }}" style="--album-row: {{ $row }}px; --album-row-phone: {{ $rowPhone }}px">
                        @csrf
                        <div class="album__narrow album__mark" data-album-js>
                            <button class="link link--button" type="button" data-album-mark>{{ __('ftdsk.albums.screen.mark') }}</button>
                        </div>
                        @foreach ($groups as $group)
                            @if ($group['name'] !== '')
                                <h3 class="album__group">{{ $group['name'] }} <span class="muted small">{{ count($group['tiles']) }}</span></h3>
                            @endif
                            <ul class="grid @if ($group['name'] === '') album__loose @endif">
                                @foreach ($group['tiles'] as $tile)
                                    <li class="grid__item" style="{{ $tile['style'] }}">
                                        <label class="album__tile" data-view="{{ $tile['view'] }}">
                                            <span class="pick album__frame">
                                                <i class="grid__ratio"></i>
                                                <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="" loading="lazy">
                                                <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                                                @if ($tile['hearts'] > 0)
                                                    <span class="album__hearts">@include('partials.heart-icon') {{ $tile['hearts'] }}</span>
                                                @endif
                                                <span class="album__cover-mark" @if ($tile['id'] !== ($cover['id'] ?? null)) hidden @endif>{{ __('ftdsk.cover.mark') }}</span>
                                            </span>
                                            <span class="album__file">{{ $tile['name'] }}</span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                        <div class="actions album__delete">
                            <label><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.albums.photos.confirm') }}</label>
                            <button class="button button--outline" type="submit">{{ __('ftdsk.albums.photos.delete') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <aside class="album__settings" aria-labelledby="album-settings">
            <div class="album__settings-head">
                <h2 class="album__settings-title" id="album-settings">{{ __('ftdsk.albums.screen.settings') }}</h2>
                <button class="link link--button album__toggle album__wide" type="button" aria-labelledby="album-settings" data-album-js data-album-toggle></button>
                <button class="link link--button album__sheet-close" type="button" data-album-sheet-close>{{ __('ftdsk.gallery.slideshow.close') }}</button>
            </div>
            <dl class="album__rows">
                <div class="album__row" data-share-row="access">
                    <dt class="muted small">{{ __('ftdsk.albums.column.access') }}</dt>
                    <dd>{{ $access }}</dd>
                    <dd><a class="link small" href="{{ route('app.albums.access', ['album' => $album->id]) }}">{{ __('ftdsk.albums.screen.change') }}</a></dd>
                </div>
                <div class="album__row" data-share-row="pin" data-off="{{ __('pin.off') }}">
                    <dt class="muted small">{{ __('pin.title') }}</dt>
                    <dd>{{ $album->download_pin_encrypted ?? __('pin.off') }}</dd>
                    <dd><a class="link small" href="{{ route('app.albums.access', ['album' => $album->id]) }}#pin">{{ __('ftdsk.albums.screen.change') }}</a></dd>
                </div>
                @if ($clientText !== null)
                    <div class="album__row" data-share-open>
                        <dt class="muted small">{{ __('ftdsk.share.client_text') }}</dt>
                        <dd class="album__wrap">
                            <details>
                                <summary class="link small">{{ __('ftdsk.albums.screen.show') }}</summary>
                                <textarea class="field stack__field stack__field--text" id="album-message" rows="6" readonly aria-label="{{ __('ftdsk.share.client_text') }}">{{ $clientText }}</textarea>
                            </details>
                            <button class="link link--button small" type="button" data-album-js data-album-copy="album-message" data-done="{{ __('ftdsk.albums.screen.text_copied') }}">{{ __('ftdsk.albums.screen.copy') }}</button>
                        </dd>
                    </div>
                @endif
                <div class="album__row" data-share-row="ask">
                    <dt class="muted small">{{ __('guests.ask.title') }}</dt>
                    <dd>{{ $ask }}</dd>
                    <dd><a class="link small" href="{{ route('app.albums.guests', ['album' => $album->id]) }}">{{ __('ftdsk.albums.screen.change') }}</a></dd>
                </div>
                <div class="album__row">
                    <dt class="muted small">{{ __('ftdsk.albums.column.cover') }}</dt>
                    <dd class="album__cover" data-album-cover>
                        @if ($cover !== null)
                            <img src="{{ $cover['thumb'] }}" alt="">
                            <span class="small">{{ $cover['name'] }}</span>
                        @endif
                    </dd>
                    <dd><a class="link small" href="{{ route('app.albums.cover', ['album' => $album->id]) }}">{{ __('ftdsk.albums.screen.change') }}</a></dd>
                </div>
                @if ($rawUrl !== null)
                    <div class="album__row">
                        <dt class="muted small">{{ __('ftdsk.raw.link') }}</dt>
                        <dd>{{ $rawCount === 0 ? __('ftdsk.albums.screen.raw_none') : __('ftdsk.albums.screen.raw_count', ['count' => $rawCount]) }}</dd>
                        <dd><a class="link small" href="{{ $rawUrl }}">{{ __('ftdsk.albums.screen.change') }}</a></dd>
                    </div>
                @endif
            </dl>
            <ul class="album__links">
                @if ($guestUrl !== null)
                    <li class="album__narrow" data-share-open><a class="link" href="{{ $guestUrl }}" target="_blank" rel="noopener">{{ __('ftdsk.albums.screen.open_guest') }}</a></li>
                @endif
                @if ($shareUrl !== null)
                    <li class="album__narrow album__keep" data-album-js><button class="link link--button" type="button" data-album-copy="album-url" data-done="{{ __('ftdsk.gallery.zip.copied') }}">{{ __('ftdsk.share.copy_link') }}</button></li>
                @endif
                @if ($clientText !== null)
                    <li class="album__narrow" data-album-js data-share-open><button class="link link--button" type="button" data-album-copy="album-message" data-done="{{ __('ftdsk.albums.screen.text_copied') }}">{{ __('ftdsk.albums.screen.copy_client_text') }}</button></li>
                @endif
                {{-- Telefone tvarkos sąrašo nėra; kompiuteryje jis yra tik su JS, o „Skyrių tvarka“ kairėje – tik kai yra skyrių. --}}
                <li @class(['album__narrow' => $sections !== []])><a class="link" href="{{ route('app.albums.order', ['album' => $album->id]) }}">{{ __('ftdsk.albums.order.title') }}</a></li>
                <li class="album__narrow"><a class="link" href="{{ route('app.albums.guests', ['album' => $album->id]) }}">{{ __('guests.request.title') }}</a></li>
                <li><a class="link" href="{{ route('app.albums.details', ['album' => $album->id]) }}">{{ __('ftdsk.albums.details.title') }}</a></li>
                <li><a class="link" href="{{ route('app.albums.delete', ['album' => $album->id]) }}">{{ __('ftdsk.albums.trash.delete_album') }}</a></li>
            </ul>
            <div class="album__theme">
                <span class="muted small">{{ __('ftdsk.theme.label') }}</span>
                @include('partials.theme')
            </div>
        </aside>
    </div>
    {{-- Telefone „Nustatymai“: album.js perkelia į jį tą pačią koloną, kompiuteryje ji lieka vietoje. --}}
    <dialog class="album__sheet" data-album-sheet aria-labelledby="album-settings"></dialog>
    {{-- Visada puslapyje (tik nematomas): kitaip ekrano skaitytuvas naujo pranešimo nepaskelbtų. --}}
    @if ($groups !== [])
    <dialog class="album__viewer" tabindex="-1" data-album-viewer aria-label="{{ __('ftdsk.albums.screen.viewer') }}" data-position="{{ __('ftdsk.gallery.position') }}">
        <div class="album__viewer-bar">
            <span class="album__viewer-name" data-album-viewer-name></span>
            <span data-album-viewer-count></span>
            <button class="link link--button" type="button" data-album-viewer-close autofocus>{{ __('ftdsk.gallery.slideshow.close') }}</button>
        </div>
        <img class="album__viewer-image" alt="" data-album-viewer-image>
        <div class="album__viewer-bar">
            <button class="link link--button" type="button" data-album-viewer-prev>{{ __('ftdsk.gallery.previous') }}</button>
            <button class="link link--button" type="button" data-album-viewer-next>{{ __('ftdsk.gallery.next') }}</button>
        </div>
    </dialog>
    @endif

    @if ($groups !== [])
    <dialog class="album__sheet album__move" data-album-section-dialog aria-labelledby="album-move">
        <div class="album__settings-head">
            <h2 class="album__settings-title" id="album-move">{{ __('ftdsk.albums.screen.to_section_title') }}</h2>
            <button class="link link--button album__sheet-close" type="button" data-album-section-close>{{ __('ftdsk.gallery.slideshow.close') }}</button>
        </div>
        @if ($targets !== [])
            <ul class="album__targets">
                @foreach ($targets as $name)
                    <li><button class="album__target" type="button" data-album-section-to="{{ $name }}">{{ $name === '' ? __('ftdsk.albums.screen.no_section') : $name }}</button></li>
                @endforeach
            </ul>
        @endif
        <form class="album__new" data-album-section-new>
            <label class="muted small" for="album-new-section">{{ __('ftdsk.albums.screen.new_section') }}</label>
            <div class="album__new-row">
                <input class="field" id="album-new-section" type="text" maxlength="{{ \App\Services\AlbumSections::NAME_LENGTH }}" autocomplete="off" required>
                <button class="button" type="submit">{{ __('ftdsk.albums.screen.move') }}</button>
            </div>
        </form>
    </dialog>
    @endif

    <div class="album__notice" role="status" data-album-notice data-idle data-seconds="{{ $noticeSeconds }}" data-manual="{{ __('ftdsk.share.copying.copy_manually') }}">
        <span data-album-said></span>
        <button class="link link--button" type="button" data-album-action hidden></button>
        <textarea class="field stack__field stack__field--text" rows="4" readonly aria-label="{{ __('ftdsk.share.copy_text') }}" hidden></textarea>
    </div>
@endsection
