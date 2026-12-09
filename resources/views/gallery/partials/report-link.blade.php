{{-- D-273, D-320: pranešimas apie turinį; adresas iš APP_URL, kad ReportTarget jį susietų su albumu. --}}
<p class="muted small"><a class="link" href="{{ route('report', ['url' => rtrim((string) config('app.url'), '/').'/'.request()->path()]) }}" rel="nofollow">{{ __('ftdsk.report.link') }}</a></p>
