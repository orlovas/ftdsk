@extends('layouts.album-form')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.raw.title') }}</h2>

        @if ($eraseAfter !== null)
            <p class="error">{{ __('ftdsk.raw.erase_after', ['date' => $eraseAfter]) }}</p>
        @endif
        @if (session('raw_deleted') !== null)
            <p role="status">{{ __('ftdsk.raw.deleted', ['count' => session('raw_deleted'), 'days' => (int) config('ftdsk.trash.days')]) }}</p>
        @endif
        @if (session('raw_restored') !== null)
            <p role="status">{{ __('ftdsk.raw.restored', ['count' => session('raw_restored')]) }}</p>
        @endif
        @if (session('raw_guests_saved'))
            <p role="status">{{ __('ftdsk.raw.guests.saved') }}</p>
        @endif
        @foreach ($errors->all() as $message)
            <p class="error" role="alert">{{ $message }}</p>
        @endforeach

        @if ($upload !== null)
            @include('app._raw-upload')
        @endif
        @if ($usage !== null)
            <div class="stack stack--tight">
                <div class="meter stack__field" aria-hidden="true"><div class="meter__fill" style="width: {{ $usage['percent'] }}%"></div></div>
                <p class="muted small">{{ $usage['text'] }}</p>
            </div>
        @endif

        @if ($refused->isNotEmpty())
            <h3 class="label">{{ __('ftdsk.raw.refused') }}</h3>
            <ul class="rows">
                @foreach ($refused as $name)
                    <li class="rows__item"><span class="rows__main error">{{ $name }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="form__section" aria-labelledby="raw-files">
        <h2 class="form__heading" id="raw-files">{{ __('ftdsk.raw.files') }}</h2>
        @if ($files->isEmpty())
            <p class="muted">{{ __('ftdsk.raw.empty') }}</p>
        @else
            <form class="stack" method="post" action="{{ route('app.albums.raw.delete', ['album' => $album->id]) }}">
                @csrf
                <ul class="rows stack__field">
                    @foreach ($files as $file)
                        <li class="rows__item">
                            @if ($file['ready'])
                                <label class="choice__label form__choice form__raw"><input type="checkbox" name="raw[]" value="{{ $file['id'] }}" @checked(in_array($file['id'], (array) old('raw'), true))> <span>{{ $file['name'] }}</span></label>
                            @else
                                <span class="form__raw">{{ $file['name'] }}</span>
                            @endif
                            <span class="muted small">{{ $file['size'] }} · {{ $file['status'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <div>
                    <label class="choice__label form__choice"><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.raw.confirm') }}</label>
                    <button class="link link--button" type="submit">{{ __('ftdsk.raw.delete_selected') }}</button>
                </div>
            </form>
        @endif
        @if ($download !== null)
            {{-- Juodas ekrane vienas: kol galima įkelti, tai „Pasirinkti aplanką“. --}}
            <div class="form__raw-download">
                @include('partials.raw-download', ['outline' => $upload !== null])
            </div>
        @endif
    </section>

    @if ($guests !== null)
        <section class="form__section" aria-labelledby="raw-guests">
            <h2 class="form__heading" id="raw-guests">{{ __('ftdsk.raw.guests.title') }}</h2>
            <form class="stack" method="post" action="{{ route('app.albums.raw.guests', ['album' => $album->id]) }}">
                @csrf
                <div>
                    <label class="choice__label form__choice"><input type="checkbox" name="raw_for_guests" value="1" aria-describedby="raw-guests-hint" @checked($guests['allowed'])> {{ __('ftdsk.raw.guests.label') }}</label>
                    <p class="choice__hint muted small" id="raw-guests-hint">{{ __('ftdsk.raw.guests.hint') }}</p>
                </div>
                @if ($guests['url'] !== null)
                    <p class="small form__address">{{ __('ftdsk.raw.guests.link') }}: <a class="link" href="{{ $guests['url'] }}">{{ $guests['url'] }}</a></p>
                @endif
                <button class="button button--outline" type="submit">{{ __('ftdsk.raw.guests.save') }}</button>
            </form>
        </section>
    @endif

    @if ($trash->isNotEmpty())
        <section class="form__section" aria-labelledby="raw-trash">
            <h2 class="form__heading" id="raw-trash">{{ __('ftdsk.albums.trash.title') }}</h2>
            <form class="stack" method="post" action="{{ route('app.albums.raw.restore', ['album' => $album->id]) }}">
                @csrf
                <ul class="rows stack__field">
                    @foreach ($trash as $file)
                        <li class="rows__item">
                            <label class="choice__label form__choice form__raw"><input type="checkbox" name="raw[]" value="{{ $file['id'] }}"> <span>{{ $file['name'] }}</span></label>
                            <span class="muted small">{{ $file['size'] }} · {{ __('ftdsk.albums.trash.until', ['date' => $file['until']]) }}</span>
                        </li>
                    @endforeach
                </ul>
                <button class="button button--outline" type="submit">{{ __('ftdsk.albums.trash.restore_selected') }}</button>
            </form>
        </section>
    @endif
@endsection
