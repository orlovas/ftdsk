<section class="form__group" aria-labelledby="billing-sub-heading">
    <h2 class="form__label" id="billing-sub-heading">{{ __('billing.sub.heading') }}</h2>
    <div class="form__content">
        @if (session('billing_done'))
            <p role="status">{{ __('billing.sub.done.'.session('billing_done')) }}</p>
        @endif
        @if (request('card') === 'sent')
            <p role="status">{{ __('billing.sub.card_sent') }}</p>
        @endif
        <p>{{ __('billing.subscribed') }}</p>

        <ul class="rows">
            <li class="rows__item">
                <strong class="rows__main form__fact form__plan">{{ $sub['plan'] }}</strong>
                @if ($sub['switchTo'])
                    <form method="post" action="{{ route('app.billing.interval') }}">
                        @csrf
                        <input type="hidden" name="interval" value="{{ $sub['switchTo'] }}">
                        <button class="link link--button" type="submit">{{ __('billing.sub.to_'.$sub['switchTo']) }}</button>
                    </form>
                    <p class="muted small form__row-note">{{ __('billing.sub.switch_hint') }}</p>
                @endif
            </li>
            @if ($sub['pending'])
                <li class="rows__item">
                    <span class="rows__main form__fact">{{ $sub['pending'] }}</span>
                    @if ($sub['canRevert'])
                        <form method="post" action="{{ route('app.billing.interval.revert') }}">
                            @csrf
                            <button class="link link--button" type="submit">{{ __('billing.sub.revert') }}</button>
                        </form>
                    @endif
                </li>
            @endif
            @foreach ($sub['lines'] as $line)
                <li class="rows__item"><span class="rows__main form__fact">{{ $line }}</span></li>
            @endforeach
            @if ($sub['card'] || $sub['canCard'])
                <li class="rows__item">
                    <span class="rows__main form__fact">{{ $sub['card'] ?? __('billing.sub.card_unknown') }}</span>
                    @if ($sub['canCard'])
                        <form method="post" action="{{ route('app.billing.card') }}">
                            @csrf
                            <button class="link link--button" type="submit">{{ __('billing.sub.change_card') }}</button>
                        </form>
                    @endif
                </li>
            @endif
        </ul>

        @if ($sub['canResume'])
            <form method="post" action="{{ route('app.billing.resume') }}">
                @csrf
                <button class="button form__resume" type="submit">{{ __('billing.sub.resume') }}</button>
            </form>
        @endif
    </div>
</section>
