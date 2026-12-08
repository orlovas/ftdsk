@switch($name)
    @case('heart')
        <svg width="{{ $size ?? 18 }}" height="{{ $size ?? 18 }}" viewBox="0 0 24 24" fill="{{ ($filled ?? false) ? 'currentColor' : 'none' }}" stroke="{{ ($filled ?? false) ? 'none' : 'currentColor' }}" stroke-width="1.8" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.1C.9 8.5 3 5 6.5 5c2 0 3.6 1.1 4.5 2.6l1 1.5 1-1.5C13.9 6.1 15.5 5 17.5 5 21 5 23.1 8.5 21.6 11.9 19.5 16.4 12 21 12 21z"/></svg>
        @break
    @case('play')
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg>
        @break
    @case('download')
        <svg width="{{ $size ?? 16 }}" height="{{ $size ?? 16 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3v13M6 11l6 6 6-6M4 21h16"/></svg>
        @break
@endswitch
