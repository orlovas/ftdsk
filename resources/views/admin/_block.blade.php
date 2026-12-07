{{-- Albumo blokavimas ir nuėmimas (R2, D-272): bendra pranešimo ir albumo kortelėms. Parametrai: $album (su blocked_*),
     $reportId (pranešimas arba null), $canBlock, $canUnblock. Teisę ir kodą tikrina AuthorizeAdminAction. --}}
<h2 class="label">{{ __('admin.block.title') }}</h2>
@if ($album->blocked_at !== null)
    <p>{{ __('admin.block.blocked_since', ['date' => \App\Support\DisplayTime::format($album->blocked_at)]) }}</p>
    <p class="prewrap muted">{{ $album->blocked_reason }}</p>
    @if ($canUnblock)
        <form class="form-contents" method="post" action="{{ route('admin.albums.unblock', ['id' => $album->id]) }}">
            @csrf
            @include('admin._step_up', ['id' => 'unblock-code'])
            <button class="button" type="submit">{{ __('admin.block.unblock') }}</button>
        </form>
    @endif
@elseif ($canBlock)
    <form class="form-contents stack" method="post" action="{{ route('admin.albums.block', ['id' => $album->id]) }}">
        @csrf
        @if ($reportId !== null)
            <input type="hidden" name="report_id" value="{{ $reportId }}">
        @endif
        <p class="muted small">{{ __('admin.block.hint') }}</p>
        <label class="label" for="block-reason">{{ __('admin.block.reason') }}</label>
        <textarea class="field stack__field stack__field--text" id="block-reason" name="reason" rows="5" required>{{ old('reason') }}</textarea>
        @error('reason')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
        @include('admin._step_up', ['id' => 'block-code'])
        <button class="button" type="submit">{{ __('admin.block.submit') }}</button>
    </form>
@else
    <p class="muted">{{ __('admin.block.not_blocked') }}</p>
@endif
