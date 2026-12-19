<section class="stack" aria-labelledby="billing-sub-heading">
    <h2 class="subtitle" id="billing-sub-heading">{{ __('billing.sub.heading') }}</h2>

    <p>{{ __('billing.subscribed') }}</p>

    @if (session('billing_done'))
        <p role="status">{{ __('billing.sub.done.'.session('billing_done')) }}</p>
    @endif
    @if (request('card') === 'sent')
        <p role="status">{{ __('billing.sub.card_sent') }}</p>
    @endif

    <p><strong>{{ $sub['plan'] }}</strong></p>
    @foreach ($sub['lines'] as $line)
        <p>{{ $line }}</p>
    @endforeach
    @if ($sub['card'])
        <p>{{ $sub['card'] }}</p>
    @endif
    @if ($sub['pending'])
        <p>{{ $sub['pending'] }}</p>
    @endif

    <div class="actions">
        @if ($sub['canCancel'])
            <form method="post" action="{{ route('app.billing.cancel') }}">
                @csrf
                <button class="button button--secondary" type="submit">{{ __('billing.sub.cancel') }}</button>
            </form>
        @endif
        @if ($sub['canResume'])
            <form method="post" action="{{ route('app.billing.resume') }}">
                @csrf
                <button class="button" type="submit">{{ __('billing.sub.resume') }}</button>
            </form>
        @endif
        @if ($sub['canCard'])
            <form method="post" action="{{ route('app.billing.card') }}">
                @csrf
                <button class="button button--secondary" type="submit">{{ __('billing.sub.change_card') }}</button>
            </form>
        @endif
        @if ($sub['switchTo'])
            <form method="post" action="{{ route('app.billing.interval') }}">
                @csrf
                <input type="hidden" name="interval" value="{{ $sub['switchTo'] }}">
                <button class="button button--secondary" type="submit">{{ __('billing.sub.to_'.$sub['switchTo']) }}</button>
            </form>
            <p class="muted small">{{ __('billing.sub.switch_hint') }}</p>
        @endif
        @if ($sub['canRevert'])
            <form method="post" action="{{ route('app.billing.interval.revert') }}">
                @csrf
                <button class="button button--secondary" type="submit">{{ __('billing.sub.revert') }}</button>
            </form>
        @endif
    </div>
</section>
