{{-- Nuotraukos viena po kitos krenta į archyvo dėžę; priekinė jos sienelė jas uždengia. --}}
<svg class="art" width="84" height="68" viewBox="0 0 168 136" aria-hidden="true">
    <path d="M36 72 L48 58 L120 58 L132 72"/>
    @foreach ([1, 2, 3] as $photo)
        <g class="art__drop art__drop--{{ $photo }}">
            <rect class="art__solid" x="62" y="6" width="44" height="32"/>
            <path d="M62 32 L76 20 L86 28 L94 22 L106 32"/>
        </g>
    @endforeach
    <rect class="art__solid" x="36" y="72" width="96" height="56"/>
    <path d="M72 88 L96 88"/>
</svg>
