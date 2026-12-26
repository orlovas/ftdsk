{{-- Fotografo nuorodos ir užsakymo mygtukas ($author – AuthorCard): galerijos pabaigoje ir fotografo puslapyje. --}}
@if ($author['website'] !== null || $author['instagram'] !== null)
    <p class="gallery__links">
        @if ($author['website'] !== null)
            <a class="link" href="{{ $author['website'] }}" rel="noreferrer nofollow">{{ $author['website_label'] }}</a>
        @endif
        @if ($author['instagram'] !== null)
            <a class="link" href="{{ $author['instagram_url'] }}" rel="noreferrer nofollow">{{ __('ftdsk.gallery.instagram', ['name' => $author['instagram']]) }}</a>
        @endif
    </p>
@endif

@if ($author['booking'] !== null)
    <a class="button" href="{{ $author['booking'] }}" rel="noreferrer nofollow">{{ __('ftdsk.gallery.book') }}</a>
@endif
