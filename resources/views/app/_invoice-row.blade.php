<li class="rows__item">
    <div class="rows__main form__fact"><span>{{ $invoice['number'] }}</span><span class="muted small">{{ $invoice['about'] }}</span></div>
    @if ($invoice['url'] === null)
        <span class="muted small">{{ __('invoice.list.preparing') }}</span>
    @else
        <a class="link" href="{{ $invoice['url'] }}">{{ __('invoice.list.download') }}</a>
    @endif
</li>
