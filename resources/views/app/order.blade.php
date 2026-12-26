@extends('layouts.album-form')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.albums.order.title') }}</h2>

        @if (session('order_saved'))
            <p role="status">{{ __('ftdsk.albums.order.saved') }}</p>
        @endif
        @foreach (['mode', 'photos', 'section', 'direction'] as $field)
            @error($field)
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
        @endforeach

        <p class="muted small">{{ __('ftdsk.albums.order.lead') }}</p>

        <form class="stack" method="post" action="{{ route('app.albums.order.update', ['album' => $album->id]) }}">
            @csrf
            <fieldset class="choices stack__field">
                <legend class="visually-hidden">{{ __('ftdsk.albums.order.title') }}</legend>
                @foreach ($modes as $mode)
                    <label class="choice__label form__choice"><input type="radio" name="mode" value="{{ $mode }}" @checked($album->sort_mode === $mode)> {{ __('ftdsk.albums.order.mode.'.$mode) }}</label>
                @endforeach
            </fieldset>
            <button class="button" type="submit">{{ __('ftdsk.albums.order.save') }}</button>
        </form>
    </section>

    @if (count($sections) > 1)
        <section class="form__section" aria-labelledby="order-sections">
            <h2 class="form__heading" id="order-sections">{{ __('ftdsk.albums.order.sections') }}</h2>
            <ul class="rows">
                @foreach ($sections as $name)
                    <li class="rows__item">
                        <span class="rows__main form__fact">{{ $name }}</span>
                        <form class="actions form__actions" method="post" action="{{ route('app.albums.order.sections', ['album' => $album->id]) }}">
                            @csrf
                            <input type="hidden" name="section" value="{{ $name }}">
                            <button class="link link--button" type="submit" name="direction" value="up" @disabled($loop->first)>{{ __('ftdsk.albums.order.up') }}</button>
                            <button class="link link--button" type="submit" name="direction" value="down" @disabled($loop->last)>{{ __('ftdsk.albums.order.down') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($tiles->isNotEmpty())
        <section class="form__section" aria-labelledby="order-photos">
            <h2 class="form__heading" id="order-photos">{{ __('ftdsk.albums.order.photos') }}</h2>
            <p class="muted small">{{ __('ftdsk.albums.order.photos_lead') }}</p>
            {{-- Tas pats be JS. Rankinę tvarką jau pradėjus ar suklydus lieka atverta. --}}
            <details{{ $album->sort_mode === \App\Support\PhotoOrder::MANUAL || $errors->has('photos') ? ' open' : '' }}>
                <summary class="link">{{ __('ftdsk.albums.order.here') }}</summary>
                <form class="stack" method="post" action="{{ route('app.albums.order.photos', ['album' => $album->id]) }}">
                    @csrf
                    <div class="actions form__actions">
                        <button class="button button--outline" type="submit" name="to" value="start">{{ __('ftdsk.albums.order.to_start') }}</button>
                        <button class="button button--outline" type="submit" name="to" value="end">{{ __('ftdsk.albums.order.to_end') }}</button>
                    </div>
                    <div class="stack__field">
                    @foreach ($tiles->groupBy('section', preserveKeys: true) as $name => $inSection)
                        @if ((string) $name !== '')
                            <h3 class="label form__tiles-name">{{ $name }}</h3>
                        @endif
                        <ul class="grid grid--picker">
                            @foreach ($inSection as $index => $tile)
                                <li class="grid__item" style="{{ $tile['style'] }}">
                                    <label class="pick">
                                        <input type="checkbox" name="photos[]" value="{{ $tile['id'] }}">
                                        <i class="grid__ratio"></i>
                                        <img class="grid__image" src="{{ $tile['thumb'] }}" width="{{ $tile['width'] }}" height="{{ $tile['height'] }}" alt="{{ __('ftdsk.gallery.photo', ['number' => $index + 1]) }}" loading="lazy">
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                    </div>
                </form>
            </details>
        </section>
    @endif
@endsection
