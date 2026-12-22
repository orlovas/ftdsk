{{-- ToS 5.7: visi paskyros dokumentai. Be PDF – ką tik išduotas: failą netrukus sukurs ftdsk:invoice-pdfs. --}}
<section class="stack">
    <h2 class="label">{{ __('invoice.list.title') }}</h2>
    <ul class="rows">
        @foreach ($invoices as $invoice)
            <li class="rows__item">
                <span class="rows__main"><strong>{{ $invoice['number'] }}</strong><span class="muted small">{{ $invoice['about'] }}</span></span>
                @if ($invoice['url'] === null)
                    <span class="muted small">{{ __('invoice.list.preparing') }}</span>
                @else
                    <a class="link" href="{{ $invoice['url'] }}">{{ __('invoice.list.download') }}</a>
                @endif
            </li>
        @endforeach
    </ul>
</section>
