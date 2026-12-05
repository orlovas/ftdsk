{{-- Administravimo karkasas (B1): bendras išdėstymas, navigacija žodžiais, dešinėje – el. paštas ir atsijungimas. --}}
@extends('layouts.app')

@section('nav')
    @foreach (\App\Admin\Navigation::links() as $link)
        <a class="link" href="{{ $link['url'] }}" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
    @endforeach
    <span class="muted small">{{ auth('admin')->user()?->email }}</span>
    <form method="post" action="{{ route('admin.logout') }}">
        @csrf
        <button class="link link--button" type="submit">{{ __('admin.logout') }}</button>
    </form>
@endsection