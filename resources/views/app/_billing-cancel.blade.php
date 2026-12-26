{{-- Prenumeratos pabaiga – puslapio gale: atšaukti ir ToS 12.1 atsisakymas per 14 dienų. --}}
@if ($sub['canCancel'] || $sub['withdraw'])
    <section class="form__group" aria-labelledby="billing-end">
        <h2 class="form__label" id="billing-end">{{ __('billing.sub.end') }}</h2>
        <div class="form__content">
            @if ($sub['canCancel'])
                <form method="post" action="{{ route('app.billing.cancel') }}">
                    @csrf
                    <button class="link link--button" type="submit">{{ __('billing.sub.cancel') }}</button>
                </form>
            @endif

            {{-- Išskleidžiama, kad ftdsk+ nesibaigtų nuo vieno netyčinio paspaudimo. --}}
            @if ($sub['withdraw'])
                <details>
                    <summary>{{ __('billing.sub.withdraw') }}</summary>
                    <p>{{ $sub['withdraw']['text'] }}</p>
                    @if ($sub['withdraw']['receipt'] !== null)
                        <p>{{ $sub['withdraw']['receipt'] }}</p>
                    @endif
                    @if ($sub['withdraw']['cents'] !== null)
                        <form method="post" action="{{ route('app.billing.withdraw') }}">
                            @csrf
                            <input type="hidden" name="refund" value="{{ $sub['withdraw']['cents'] }}">
                            <button class="button button--outline" type="submit">{{ __('billing.sub.withdraw_confirm') }}</button>
                        </form>
                    @endif
                </details>
            @endif
        </div>
    </section>
@endif
