{{-- Albumo ekrano (app/photos) paveikslėlis: tie patys stiliai (album.css) ir užrašai, bet be nuorodų ir valdiklių.
     Platus ekranas ir telefonas, kaip tikrame, skiriasi tik klasėmis album__wide ir album__narrow. --}}
<div class="landing-album" role="img" aria-label="{{ __('landing.album.label') }}" style="--album-row: {{ $albumRow }}px; --album-row-phone: {{ $albumRowPhone }}px">
    <div class="album__head">
        <div class="album__narrow album__top">
            <span class="link album__back">{{ __('ftdsk.albums.screen.back') }}</span>
            <span class="link">{{ __('ftdsk.albums.screen.settings') }}</span>
        </div>
        <div class="album__name">
            <p class="album__title display-font">{{ __('landing.sample.album') }}</p>
            <p class="muted small">{{ $sampleShotOn }} · <span class="album__narrow">{{ __('ftdsk.access.mode.open') }} · </span>{{ __('ftdsk.share.state.published') }}</p>
        </div>
        <div class="album__actions">
            <span class="link album__wide">{{ __('ftdsk.albums.screen.open_guest') }}</span>
            <span class="button button--outline">
                <span class="album__wide">{{ __('ftdsk.albums.screen.add') }}</span>
                <span class="album__narrow">{{ __('ftdsk.albums.screen.add_short') }}</span>
            </span>
            <span class="button album__share"><x-icon name="share" />{{ __('ftdsk.albums.screen.share') }}</span>
        </div>
    </div>

    <div class="album__body">
        <div class="album__sections">
            <p class="label album__wide">{{ __('ftdsk.gallery.sections') }}</p>
            <span class="album__section" aria-current="page"><span>{{ __('ftdsk.albums.screen.all') }}</span> <span class="muted small">{{ $sampleTotal }}</span></span>
            @foreach ($albumSections as $key => $section)
                <span class="album__section"><span>{{ __('landing.album.'.$key) }}</span> <span class="muted small">{{ $section['count'] }}</span></span>
            @endforeach
            <span class="link small album__wide album__order">{{ __('ftdsk.albums.order.sections') }}</span>
            <p class="label album__wide album__guests">{{ __('ftdsk.albums.screen.guests') }}</p>
            @foreach ($albumGuests as $guest)
                <span class="album__section album__guest">
                    <span class="album__email">{{ $guest['email'] }}</span>
                    <span class="muted small">{{ $guest['count'] }}</span>
                    <span class="muted small album__wide album__state">{{ $guest['submitted'] === null ? __('ftdsk.albums.screen.choosing') : __('guests.submitted', ['when' => $guest['submitted']]) }}</span>
                </span>
            @endforeach
            <span class="link small album__wide album__order">{{ __('guests.request.title') }}</span>
        </div>

        <div class="album__main">
            <div class="album__tools album__wide">
                <p class="album__heading">{{ __('ftdsk.albums.screen.all_photos') }}</p>
                <div class="album__controls">
                    <span class="album__control">{{ __('ftdsk.albums.screen.order') }} <span class="field landing-album__field">{{ __('ftdsk.albums.order.mode.time') }}</span></span>
                    <span class="ghost"><x-icon name="grid" />{{ __('ftdsk.albums.screen.view') }}</span>
                </div>
            </div>
            <div class="album__scroll">
                <div class="album__narrow album__mark"><span class="link">{{ __('ftdsk.albums.screen.mark') }}</span></div>
                @foreach ($albumSections as $key => $section)
                    <p class="album__group">{{ __('landing.album.'.$key) }} <span class="muted small">{{ $section['count'] }}</span></p>
                    <div class="grid">
                        @foreach ($section['tiles'] as $tile)
                            <div class="grid__item" style="--ratio: {{ $tile['ratio'] }}">
                                <span class="album__tile">
                                    <span class="album__frame">
                                        <i class="grid__ratio"></i>
                                        <img class="grid__image" src="{{ $tile['image']['src'] }}" srcset="{{ $tile['image']['srcset'] }}" sizes="{{ $tile['image']['sizes'] }}" width="{{ $tile['image']['width'] }}" height="{{ $tile['image']['height'] }}" alt="" loading="lazy">
                                        @if ($tile['hearts'] > 0)
                                            <span class="album__hearts">@include('partials.heart-icon') {{ $tile['hearts'] }}</span>
                                        @endif
                                        @if ($tile['cover'])
                                            <span class="album__cover-mark">{{ __('ftdsk.cover.mark') }}</span>
                                        @endif
                                    </span>
                                    <span class="album__file">{{ $tile['file'] }}</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        <div class="album__settings">
            <p class="album__settings-title">{{ __('ftdsk.albums.screen.settings') }}</p>
            <dl class="album__rows">
                <div class="album__row">
                    <dt class="muted small">{{ __('ftdsk.albums.column.access') }}</dt>
                    <dd>{{ __('ftdsk.access.mode.open') }}</dd>
                    <dd><span class="link small">{{ __('ftdsk.albums.screen.change') }}</span></dd>
                </div>
                <div class="album__row">
                    <dt class="muted small">{{ __('pin.title') }}</dt>
                    <dd>0427</dd>
                    <dd><span class="link small">{{ __('ftdsk.albums.screen.change') }}</span></dd>
                </div>
                <div class="album__row">
                    <dt class="muted small">{{ __('ftdsk.share.client_text') }}</dt>
                    <dd class="album__wrap"><span class="link small">{{ __('ftdsk.albums.screen.show') }}</span> <span class="link small">{{ __('ftdsk.albums.screen.copy') }}</span></dd>
                </div>
                <div class="album__row">
                    <dt class="muted small">{{ __('guests.ask.title') }}</dt>
                    <dd>{{ __('guests.ask.action') }}</dd>
                    <dd><span class="link small">{{ __('ftdsk.albums.screen.change') }}</span></dd>
                </div>
                @foreach (collect($albumSections)->pluck('tiles')->flatten(1)->where('cover') as $tile)
                    <div class="album__row">
                        <dt class="muted small">{{ __('ftdsk.albums.column.cover') }}</dt>
                        <dd class="album__cover">
                            <img src="{{ $tile['image']['src'] }}" srcset="{{ $tile['image']['srcset'] }}" sizes="96px" width="{{ $tile['image']['width'] }}" height="{{ $tile['image']['height'] }}" alt="" loading="lazy">
                            <span class="small">{{ $tile['file'] }}</span>
                        </dd>
                        <dd><span class="link small">{{ __('ftdsk.albums.screen.change') }}</span></dd>
                    </div>
                @endforeach
            </dl>
            <span class="link">{{ __('ftdsk.albums.details.title') }}</span>
        </div>
    </div>
</div>
