<form class="gallery__lang" method="post" action="{{ route('gallery.locale') }}" aria-label="{{ __('ftdsk.gallery.locale.label') }}">
    @csrf
    <input type="hidden" name="return" value="{{ request()->getRequestUri() }}">
    @foreach (\App\Http\GuestLocale::supported() as $code)
        <button class="link link--button small gallery__lang-option" type="submit" name="locale" value="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ __('ftdsk.gallery.locale.'.$code) }}</button>
    @endforeach
</form>
