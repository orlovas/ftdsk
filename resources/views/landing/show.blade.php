@extends('layouts.landing')

@section('content')
    <header class="landing-wrap landing-header">
        <a href="{{ $canonicalUrl }}" class="display-font landing-brand">{{ __('ftdsk.brand') }}</a>
        <nav aria-label="{{ __('landing.nav.label') }}" class="landing-nav">
            <a href="#pavyzdys" class="landing-hide-m">{{ __('landing.nav.sample') }}</a>
            <a href="#galimybes" class="landing-hide-m">{{ __('landing.nav.features') }}</a>
            <a href="#kainos" class="landing-hide-m">{{ __('landing.nav.pricing') }}</a>
            <a href="{{ $switchLocaleUrl }}" hreflang="{{ $switchLocaleCode }}" class="landing-nav__lang">{{ __('landing.nav.switch_lang') }}</a>
            <a href="{{ route('login') }}">{{ __('landing.nav.login') }}</a>
            <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary landing-btn--sm">{{ __('landing.cta.start_free') }}</a>
        </nav>
    </header>

    <main class="landing-main">
        <section class="landing-wrap landing-hero">
            <h1 class="display-font landing-hero__title">{{ __('landing.hero.title_line_1') }}<br>{{ __('landing.hero.title_line_2', ['price' => $priceMonthly]) }}</h1>
            <p class="landing-hero__clarify">{{ __('landing.hero.unlimited_note') }} <a href="{{ route('legal.terms') }}#4">{{ __('landing.footer.terms') }}</a></p>
            <div class="landing-hero__row">
                <p class="landing-hero__lead">{{ __('landing.hero.lead') }}</p>
                <div class="landing-hero__actions">
                    <div class="landing-hero__buttons">
                        <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary">{{ __('landing.cta.start_free') }}</a>
                        <a href="{{ $demoUrl }}" class="landing-btn landing-btn--secondary">{{ __('landing.hero.cta_secondary') }}</a>
                    </div>
                    <span class="landing-hero__note">{{ __('landing.hero.note', ['free' => $freeQuota]) }}</span>
                </div>
            </div>
        </section>

        <figure class="landing-cover-wrap">
            <div class="landing-cover">
                <img
                    class="landing-cover__img"
                    src="{{ $coverImage['src'] }}"
                    srcset="{{ $coverImage['srcset'] }}"
                    sizes="{{ $coverImage['sizes'] }}"
                    width="{{ $coverImage['width'] }}"
                    height="{{ $coverImage['height'] }}"
                    alt="{{ __('landing.cover.alt') }}"
                    fetchpriority="high"
                >
                <div class="landing-cover__overlay">
                    <div class="landing-cover__meta">
                        <span class="landing-cover__photographer">{{ __('landing.cover.photographer') }}</span>
                        <span class="display-font landing-cover__title">{{ __('landing.cover.album') }}</span>
                        <span class="landing-cover__date">{{ __('landing.cover.meta') }}</span>
                    </div>
                    <a href="{{ $demoUrl }}" class="landing-btn landing-btn--inverted">{{ __('landing.cover.cta') }}</a>
                </div>
            </div>
            <figcaption class="landing-cover__caption">
                <span>{{ __('landing.cover.caption') }}</span>
                <span class="landing-hide-m">{{ __('landing.cover.credit') }}</span>
            </figcaption>
        </figure>

        <section id="pavyzdys" class="landing-wrap landing-section">
            <div class="landing-two landing-two--end">
                <h2 class="display-font landing-h2">{{ __('landing.sample.title') }}</h2>
                <p class="landing-sample__lead">{{ __('landing.sample.lead') }}</p>
            </div>

            <div class="landing-gallery-bar" aria-hidden="true">
                <div class="landing-gallery-bar__meta">
                    <strong>{{ __('landing.sample.album') }}</strong>
                    <span>{{ __('landing.sample.count') }}</span>
                </div>
                <div class="landing-gallery-bar__chips">
                    <span class="landing-chip">
                        @include('landing.partials.icon', ['name' => 'heart', 'size' => 16, 'filled' => true])
                        {{ __('landing.sample.favorites') }}
                    </span>
                    <span class="landing-chip">
                        @include('landing.partials.icon', ['name' => 'play'])
                        {{ __('landing.sample.slideshow') }}
                    </span>
                    <span class="landing-chip landing-chip--solid">
                        @include('landing.partials.icon', ['name' => 'download', 'size' => 16])
                        {{ __('landing.sample.download_all') }}
                    </span>
                </div>
            </div>

            <div class="landing-jr">
                @foreach ($samplePhotos as $photo)
                    <figure class="landing-jr__item" style="--a: {{ $photo['ratio'] }}">
                        <img
                            src="{{ $photo['src'] }}"
                            srcset="{{ $photo['srcset'] }}"
                            sizes="{{ $photo['sizes'] }}"
                            width="{{ $photo['width'] }}"
                            height="{{ $photo['height'] }}"
                            alt="{{ __('landing.sample.photos.'.$photo['key']) }}"
                            loading="lazy"
                        >
                        @if ($photo['favorite'])
                            <span class="landing-heart" aria-hidden="true">
                                @include('landing.partials.icon', ['name' => 'heart', 'size' => 18, 'filled' => true])
                            </span>
                        @endif
                    </figure>
                @endforeach
            </div>
        </section>

        <section class="landing-dark">
            <div class="landing-wrap landing-two landing-two--center">
                <figure class="landing-dark__figure">
                    <img
                        class="landing-dark__img"
                        src="{{ $darkPhoto['src'] }}"
                        srcset="{{ $darkPhoto['srcset'] }}"
                        sizes="{{ $darkPhoto['sizes'] }}"
                        width="{{ $darkPhoto['width'] }}"
                        height="{{ $darkPhoto['height'] }}"
                        alt="{{ __('landing.sample.photos.g_dip') }}"
                        loading="lazy"
                    >
                    <div class="landing-dark__meta" aria-hidden="true">
                        <span>{{ __('landing.access.counter') }}</span>
                        <span class="landing-dark__icons">
                            <span class="landing-dark__icon">
                                @include('landing.partials.icon', ['name' => 'heart', 'size' => 20, 'filled' => false])
                            </span>
                            <span class="landing-dark__icon">
                                @include('landing.partials.icon', ['name' => 'download', 'size' => 20])
                            </span>
                        </span>
                    </div>
                </figure>
                <div>
                    <h2 class="display-font landing-h2 landing-h2--sm landing-dark__title">{{ __('landing.access.title') }}</h2>
                    <dl class="landing-modes">
                        @foreach (__('landing.access.modes') as $mode)
                            <div class="landing-modes__row">
                                <dt class="landing-modes__term">{{ $mode['title'] }}</dt>
                                <dd class="landing-modes__desc">{{ $mode['text'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </section>

        <section id="galimybes" class="landing-wrap landing-section landing-two landing-two--center">
            <div class="landing-phone-wrap">
                <div class="landing-phone" role="img" aria-label="{{ __('landing.features.phone_label') }}">
                    <div class="landing-phone__cover">
                        <img
                            src="{{ $phoneCover['src'] }}"
                            srcset="{{ $phoneCover['srcset'] }}"
                            sizes="{{ $phoneCover['sizes'] }}"
                            width="{{ $phoneCover['width'] }}"
                            height="{{ $phoneCover['height'] }}"
                            alt=""
                            loading="lazy"
                        >
                        <div class="landing-phone__overlay" aria-hidden="true">
                            <div class="display-font landing-phone__title">{{ __('landing.features.phone_title') }}</div>
                            <div class="landing-phone__meta">{{ __('landing.features.phone_meta') }}</div>
                        </div>
                    </div>
                    @foreach ($phoneThumbs as $rowIndex => $row)
                        <div class="landing-phone__row {{ $rowIndex === 1 ? 'landing-phone__row--bottom' : '' }}" aria-hidden="true">
                            @foreach ($row as $thumb)
                                <img
                                    class="landing-phone__thumb {{ $thumb['portrait'] ? 'landing-phone__thumb--top' : '' }}"
                                    style="--a: {{ $thumb['ratio'] }}"
                                    src="{{ $thumb['photo']['src'] }}"
                                    srcset="{{ $thumb['photo']['srcset'] }}"
                                    sizes="{{ $thumb['photo']['sizes'] }}"
                                    width="{{ $thumb['photo']['width'] }}"
                                    height="{{ $thumb['photo']['height'] }}"
                                    alt=""
                                    loading="lazy"
                                >
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <div>
                <h2 class="display-font landing-h2 landing-h2--sm landing-features__title">{{ __('landing.features.title') }}</h2>
                <dl class="landing-features">
                    @foreach (['subdomain', 'lightroom', 'originals', 'languages'] as $key)
                        <div>
                            <dt class="landing-features__term">
                                {{ __('landing.features.items.'.$key.'.title') }}
                                @if (\Illuminate\Support\Facades\Lang::has('landing.features.items.'.$key.'.note'))
                                    <span class="landing-features__tag">{{ __('landing.features.items.'.$key.'.note') }}</span>
                                @endif
                            </dt>
                            <dd class="landing-features__desc">{{ __('landing.features.items.'.$key.'.text', ['mb' => $maxUploadMb]) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section class="landing-wrap landing-section">
            <h2 class="display-font landing-h2 landing-h2--sm landing-trust__title">{{ __('landing.trust.title') }}</h2>
            <dl class="landing-trust">
                <div class="landing-trust__row">
                    <dt class="landing-trust__term">{{ __('landing.trust.rows.two_copies.title') }}</dt>
                    <dd class="landing-trust__desc">{{ __('landing.trust.rows.two_copies.text') }}</dd>
                </div>
                <div class="landing-trust__row">
                    <dt class="landing-trust__term">{{ __('landing.trust.rows.eu_only.title') }}</dt>
                    <dd class="landing-trust__desc">{{ __('landing.trust.rows.eu_only.text') }}</dd>
                </div>
                <div class="landing-trust__row">
                    <dt class="landing-trust__term">{{ __('landing.trust.rows.yours.title') }}</dt>
                    <dd class="landing-trust__desc">{{ __('landing.trust.rows.yours.text', ['days' => $shutdownNoticeDays]) }}</dd>
                </div>
                <div class="landing-trust__row">
                    <dt class="landing-trust__term">{{ __('landing.trust.rows.company.title') }}</dt>
                    <dd class="landing-trust__desc">
                        @if ($companyName !== null)
                            <span>{{ $companyName }}</span>
                        @endif
                        @if ($companyCode !== null)
                            <span>{{ __('landing.trust.rows.company.code', ['code' => $companyCode]) }}</span>
                        @endif
                        @if ($contactName !== null)
                            <span>{{ $contactName }}</span>
                        @endif
                        @if ($contactPhone !== null)
                            @if ($contactPhoneHref !== null)
                                <a href="{{ $contactPhoneHref }}">{{ $contactPhone }}</a>
                            @else
                                <span>{{ $contactPhone }}</span>
                            @endif
                        @endif
                        <span>{{ __('landing.trust.rows.company.invoice') }}</span>
                    </dd>
                </div>
            </dl>
        </section>

        <section id="kainos" class="landing-wrap landing-pricing">
            <h2 class="display-font landing-h2 landing-pricing__title">{{ __('landing.pricing.title') }}</h2>
            <div class="landing-two">
                <div class="landing-plan">
                    <div class="display-font landing-plan__name">{{ __('landing.pricing.free.name') }}</div>
                    <div>
                        <span class="display-font landing-plan__price">{{ $priceFree }}</span>
                    </div>
                    <ul class="landing-plan__list">
                        @foreach (__('landing.pricing.free.items', ['free' => $freeQuota]) as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                    <a href="{{ $signupUrl }}" class="landing-btn landing-btn--secondary landing-plan__cta">{{ __('landing.pricing.free.cta') }}</a>
                </div>

                <div class="landing-plan">
                    <div class="display-font landing-plan__name">{{ __('landing.pricing.plus.name') }}</div>
                    <div class="landing-plan__price-wrap">
                        <div class="landing-plan__price-row">
                            <span class="display-font landing-plan__price">{{ $priceMonthly }}</span>
                            <span class="landing-plan__period">{{ __('landing.pricing.plus.per_month') }}</span>
                        </div>
                        <span class="landing-plan__yearly">
                            @if ($yearlySavings !== null)
                                {{ __('landing.pricing.plus.yearly', ['yearly' => $priceYearly, 'savings' => $yearlySavings]) }}
                            @else
                                {{ __('landing.pricing.plus.yearly_only', ['yearly' => $priceYearly]) }}
                            @endif
                        </span>
                    </div>
                    <ul class="landing-plan__list">
                        <li>
                            <strong>{{ __('landing.pricing.plus.unlimited') }}</strong>
                            <span class="landing-plan__clarify">{{ __('landing.hero.unlimited_note') }} <a href="{{ route('legal.terms') }}#4">{{ __('landing.footer.terms') }}</a></span>
                        </li>
                        <li>{{ __('landing.pricing.plus.includes_free') }}</li>
                    </ul>
                    @if ($plusUrl !== null)
                        <a href="{{ $plusUrl }}" class="landing-btn landing-btn--primary landing-plan__cta">{{ __('landing.pricing.plus.cta') }}</a>
                    @endif
                </div>
            </div>

            <div class="landing-two landing-pricing__notes">
                <p class="landing-pricing__note"><strong>{{ __('landing.pricing.notes.migrate_title') }}</strong> {{ __('landing.pricing.notes.migrate_text', ['months' => $creditMonths]) }}</p>
                <p class="landing-pricing__note"><strong>{{ __('landing.pricing.notes.invite_title') }}</strong> {{ __('landing.pricing.notes.invite_text', ['date' => $freeUntil]) }}</p>
            </div>
            <p class="landing-pricing__note landing-pricing__note--region">{{ __('landing.pricing.notes.lithuania_only') }}</p>
        </section>

        <section class="landing-wrap landing-two landing-two--center landing-final">
            <img
                class="landing-final__img"
                src="{{ $finalPhoto['src'] }}"
                srcset="{{ $finalPhoto['srcset'] }}"
                sizes="{{ $finalPhoto['sizes'] }}"
                width="{{ $finalPhoto['width'] }}"
                height="{{ $finalPhoto['height'] }}"
                alt="{{ __('landing.final.photo_alt') }}"
                loading="lazy"
            >
            <div class="landing-final__body">
                <h2 class="display-font landing-final__title">{{ __('landing.final.title') }}</h2>
                <p class="landing-final__lead">{{ __('landing.final.lead', ['free' => $freeQuota]) }}</p>
                <a href="{{ $signupUrl }}" class="landing-btn landing-btn--primary">{{ __('landing.final.cta') }}</a>
            </div>
        </section>
    </main>

    <footer class="landing-footer">
        <div class="landing-wrap landing-footer__inner">
            <div class="landing-footer__col">
                <span class="display-font landing-footer__brand">{{ __('ftdsk.brand') }}</span>
                @if ($companyName !== null)
                    <span>{{ __('landing.footer.company_country', ['company' => $companyName]) }}</span>
                @endif
            </div>

            @if ($contactEmail !== null || $contactPhone !== null)
                <div class="landing-footer__col">
                    @if ($contactEmail !== null)
                        <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                    @endif
                    @if ($contactPhone !== null)
                        @if ($contactPhoneHref !== null)
                            <a href="{{ $contactPhoneHref }}">{{ $contactPhone }}</a>
                        @else
                            <span>{{ $contactPhone }}</span>
                        @endif
                    @endif
                </div>
            @endif

            <div class="landing-footer__col">
                <a href="{{ route('legal.terms') }}">{{ __('landing.footer.terms') }}</a>
                <a href="{{ route('legal.privacy') }}">{{ __('landing.footer.privacy') }}</a>
                @if ($reportUrl !== null)
                    <a href="{{ $reportUrl }}">{{ __('landing.footer.report') }}</a>
                @endif
            </div>

            <p class="landing-footer__credits">{{ __('landing.footer.photo_credits') }}</p>

            @include('partials.theme')
        </div>
    </footer>
@endsection
