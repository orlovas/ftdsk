{{-- Ženklas iš public/img/icons.svg. Visada puošmena: mygtukui, kuriame tik ženklas, vardą duoda jo aria-label. --}}
@props(['name'])
<svg {{ $attributes->class('icon') }} aria-hidden="true" focusable="false"><use href="{{ asset('img/icons.svg') }}?v={{ filemtime(public_path('img/icons.svg')) }}#i-{{ $name }}"/></svg>
