{{-- Svečio puslapių apačia: kalba ir tema, po jomis „ftdsk“ ir, kur yra apie ką, „Pranešti“ ($report). ZIP puslapyje – tik pirmoji eilutė. --}}
<div class="gallery__bottom">
    @include('gallery.partials.locale')
    <div class="gallery__legal">
        {{-- APP_URL, ne route('home'): fotografo subdomene maršrutas duotų subdomeno adresą. --}}
        <p class="gallery__signature small"><a class="link" href="{{ config('app.url') }}">{{ __('ftdsk.brand') }}</a></p>
        @if ($report)
            @include('gallery.partials.report-link')
        @endif
    </div>
</div>
