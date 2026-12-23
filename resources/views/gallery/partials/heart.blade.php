{{-- Širdelės mygtukas ant miniatiūros ir vienos nuotraukos peržiūroje (docs/favorites.md). --}}
<button class="heart" type="button" data-heart="{{ $photoId }}" aria-pressed="false" aria-label="{{ __('guests.gallery.mark', ['number' => \Illuminate\Support\Number::format($photoNumber)]) }}" hidden>
    @include('partials.heart-icon')
</button>
