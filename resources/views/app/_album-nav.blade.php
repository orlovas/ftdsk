{{-- Visi albumo nustatymų puslapiai: kompiuteryje kolona, telefone slenkama eilutė (kaip skyriai albumo ekrane). --}}
<nav class="album__sections" aria-labelledby="album-nav">
    <h2 class="label album__wide" id="album-nav">{{ __('ftdsk.albums.screen.settings') }}</h2>
    @foreach ([
        'access' => __('ftdsk.albums.nav.access'),
        'guests' => __('guests.link'),
        'cover' => __('ftdsk.albums.column.cover'),
        'order' => __('ftdsk.albums.order.title'),
        'details' => __('ftdsk.albums.details.title'),
        'raw' => \App\Support\RawLink::of($album, $album->account) === null ? null : __('ftdsk.raw.link'),
        'trash' => __('ftdsk.albums.nav.trash'),
        'delete' => __('ftdsk.albums.trash.delete_album'),
    ] as $page => $label)
        @if ($label !== null)
            <a class="album__section" href="{{ route('app.albums.'.$page, ['album' => $album->id]) }}" @if (request()->routeIs('app.albums.'.$page)) aria-current="page" @endif>{{ $label }}</a>
        @endif
    @endforeach
</nav>
<script src="{{ asset('js/form-nav.js') }}?v={{ filemtime(public_path('js/form-nav.js')) }}"></script>
