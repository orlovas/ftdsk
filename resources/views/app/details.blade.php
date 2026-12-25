@extends('layouts.album-form')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.albums.details.title') }}</h2>

        @if (session('details_saved'))
            <p role="status">{{ __('ftdsk.albums.details.saved') }}</p>
        @endif

        <form class="stack" method="post" action="{{ route('app.albums.details.update', ['album' => $album->id]) }}">
            @csrf
            <div class="stack stack--tight">
                <label class="label" for="album-title">{{ __('ftdsk.albums.details.name') }}</label>
                <input class="field stack__field" id="album-title" name="title" type="text" maxlength="{{ \App\Models\Album::TITLE_LENGTH }}" required
                       value="{{ old('title', $album->title) }}" @error('title') aria-invalid="true" @enderror>
                @error('title')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="stack stack--tight">
                <label class="label" for="album-date">{{ __('ftdsk.albums.details.date') }}</label>
                <input class="field form__date" id="album-date" name="shot_on" type="date"
                       value="{{ old('shot_on', $album->shot_on?->format('Y-m-d')) }}" @error('shot_on') aria-invalid="true" @enderror>
                @error('shot_on')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <p class="muted small">{{ __('ftdsk.albums.details.address') }}</p>
            <button class="button" type="submit">{{ __('ftdsk.albums.details.save') }}</button>
        </form>
    </section>
@endsection
