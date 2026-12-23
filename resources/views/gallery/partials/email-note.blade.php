{{-- Po svečio el. pašto lauku ($id – laukelio aria-describedby): kas adresą mato (DPA 6.2, tekstas žodis žodin). Privatumo politika paminima tik tada, kai jos puslapis yra. --}}
<p class="muted small" id="{{ $id }}">
    {{ __('ftdsk.gallery.email_note.text') }}
    @if (\Illuminate\Support\Facades\Lang::has('legal.privacy'))
        {!! __('ftdsk.gallery.email_note.more', ['privacy' => '<a href="'.e(rtrim((string) config('app.url'), '/').route('legal.privacy', [], false)).'" target="_blank" rel="noopener">'.e(__('ftdsk.gallery.email_note.privacy')).'</a>']) !!}
    @endif
</p>
