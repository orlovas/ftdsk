@extends('layouts.album-form')

@section('form')
    <section class="form__section" aria-labelledby="form-heading">
        <h2 class="form__heading" id="form-heading">{{ __('ftdsk.albums.trash.delete_album') }}</h2>
        <p>{{ __('ftdsk.albums.trash.delete_lead', ['days' => $days]) }}</p>

        <form class="stack" method="post" action="{{ route('app.albums.delete.store', ['album' => $album->id]) }}">
            @csrf
            <label class="choice__label form__choice"><input type="checkbox" name="confirm" value="1" required> {{ __('ftdsk.albums.trash.confirm') }}</label>
            @error('confirm')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <button class="button" type="submit">{{ __('ftdsk.albums.trash.delete_album') }}</button>
        </form>
    </section>
@endsection
