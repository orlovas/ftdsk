@extends('layouts.landing')

{{-- „/perkelti-galerijas“: perėjimas iš kitos paslaugos. Perkeliame rankiniu būdu, termino nežadame (D-280). --}}
@section('content')
    @include('landing.partials.header')

    <main class="landing-main">
        <section class="landing-wrap landing-page">
            <h1 class="display-font landing-h2">{{ __('landing.move.title') }}</h1>
            <p class="landing-page__lead">{{ __('landing.move.lead') }}</p>

            <h2 class="landing-page__sub">{{ __('landing.move.how') }}</h2>
            <ol class="landing-steps">
                @foreach (__('landing.move.steps') as $step)
                    <li><b>{{ $step['title'] }}</b> {{ $step['text'] }}</li>
                @endforeach
            </ol>

            <div class="landing-two landing-page__blocks">
                @foreach (__('landing.move.blocks', $numbers) as $block)
                    <div>
                        <h2 class="landing-page__sub">{{ $block['title'] }}</h2>
                        <p>{{ $block['text'] }}</p>
                    </div>
                @endforeach
            </div>

            <p>{{ __('landing.move.by_hand') }}</p>
            <div class="landing-page__actions">
                @if ($contactEmail !== null)
                    <a href="mailto:{{ $contactEmail }}" class="landing-btn landing-btn--primary">{{ __('landing.move.write') }}</a>
                @endif
                <a href="{{ $signupUrl }}" class="landing-btn landing-btn--secondary">{{ __('landing.cta.start_free') }}</a>
            </div>
        </section>

        {{-- Be svetimų kainų ir logotipų; rodoma ir tai, ką jie turi, o mes ne. --}}
        <section class="landing-wrap landing-section landing-compare">
            <h2 class="display-font landing-h2 landing-h2--sm">{{ __('landing.move.compare.title') }}</h2>
            <table class="landing-table landing-table--compare">
                <thead>
                    <tr>
                        <th scope="col">{{ __('landing.move.compare.feature') }}</th>
                        <th scope="col">{{ __('ftdsk.brand') }}</th>
                        @foreach (array_keys($sources) as $service)
                            <th scope="col">{{ $service }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (__('landing.move.compare.rows', $numbers) as $row)
                        <tr>
                            <th scope="row">{{ $row['label'] }}</th>
                            <td>{{ $row['ftdsk'] }}</td>
                            <td>{{ $row['pixieset'] }}</td>
                            <td>{{ $row['pictime'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="landing-sources">
                <p>{{ __('landing.move.compare.checked', ['date' => $checkedOn]) }}</p>
                <p>{{ __('landing.move.compare.sources') }}</p>
                <ul>
                    @foreach ($sources as $service => $urls)
                        @foreach ($urls as $url)
                            <li><a href="{{ $url }}" rel="nofollow" class="link">{{ $service }}: {{ parse_url($url, PHP_URL_HOST).parse_url($url, PHP_URL_PATH) }}</a></li>
                        @endforeach
                    @endforeach
                </ul>
                <p>{{ __('landing.move.compare.disclaimer') }}</p>
            </div>
        </section>
    </main>

    @include('landing.partials.footer')
@endsection
