<?php

namespace App\Http\Controllers;

use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Support\Euro;
use App\Support\Limits;
use App\Support\Locales;
use App\Support\Referral;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;

/**
 * Viešas pradinis puslapis ftdsk.com (D-247): kol vėliava išjungta, „/“ rodo esamą užsklandą, o „/en“ – 404.
 */
final class LandingController extends Controller
{
    /**
     * Sugeneruotų WebP nuotraukų matmenys (variantas => [plotis, aukštis]).
     *
     * @var array<string, array<int, array{int, int}>>
     */
    private const IMAGE_VARIANTS = [
        'cover' => [
            640 => [640, 424],
            1200 => [1200, 796],
            1920 => [1920, 1273],
        ],
        'g-dip' => [
            400 => [267, 400],
            800 => [533, 800],
            1200 => [800, 1200],
        ],
        'g-lift' => [
            400 => [400, 267],
            800 => [800, 533],
        ],
        'g-table' => [
            400 => [400, 300],
            800 => [800, 600],
        ],
        'g-champ' => [
            400 => [400, 267],
            800 => [800, 533],
        ],
        'g-shoe' => [
            400 => [400, 300],
            800 => [800, 600],
        ],
        'g-confetti' => [
            400 => [400, 265],
            800 => [800, 530],
        ],
        'g-hands' => [
            400 => [400, 267],
            800 => [800, 534],
        ],
        'g-walk' => [
            400 => [400, 267],
            800 => [800, 533],
        ],
        'cliff' => [
            400 => [400, 266],
            800 => [800, 533],
            1200 => [1200, 800],
        ],
        'family' => [
            320 => [320, 479],
            640 => [640, 959],
        ],
        'photog' => [
            400 => [400, 266],
            800 => [800, 531],
            1200 => [1200, 797],
        ],
    ];

    private const SAMPLE_GRID = [
        ['name' => 'g-lift', 'ratio' => '1.5', 'favorite' => false],
        ['name' => 'g-table', 'ratio' => '1.333', 'favorite' => true],
        ['name' => 'g-champ', 'ratio' => '1.5', 'favorite' => false],
        ['name' => 'g-dip', 'ratio' => '0.667', 'favorite' => true],
        ['name' => 'g-shoe', 'ratio' => '1.333', 'favorite' => false],
        ['name' => 'g-confetti', 'ratio' => '1.509', 'favorite' => false],
        ['name' => 'g-hands', 'ratio' => '1.5', 'favorite' => false],
        ['name' => 'g-walk', 'ratio' => '1.5', 'favorite' => false],
        ['name' => 'cliff', 'ratio' => '1.5', 'favorite' => false],
    ];

    public function show(Request $request, string $locale): View
    {
        if (! config('ftdsk.landing.enabled')) {
            // Kol pradinis puslapis neįjungtas, yra tik numatytosios kalbos senas puslapis.
            abort_unless($locale === Locales::default(), 404);

            return view('home');
        }

        $monthlyCents = (int) config('ftdsk.landing.price_monthly_cents');
        $yearlyCents = (int) config('ftdsk.landing.price_yearly_cents');
        $savingsCents = 12 * $monthlyCents - $yearlyCents;

        // Rekomendacijos kodas („ref“) lieka visose nuorodose į registraciją ir kitoje kalboje; kanoniniame adrese jo nėra.
        $ref = Referral::code($request->query('ref'));
        $query = $ref === null ? [] : ['ref' => $ref];
        $signupUrl = $this->nonEmpty(config('ftdsk.landing.signup_url')) ?? route('register', $query);
        $contactEmail = $this->nonEmpty(config('ftdsk.landing.contact_email'));
        $phone = $this->nonEmpty(config('ftdsk.landing.contact_phone'));
        $phoneDigits = $phone === null ? '' : (preg_replace('/[^\d+]/', '', $phone) ?? '');

        $cover = $this->image('cover', 1200, '(max-width: 860px) calc(100vw - 40px), calc(100vw - 80px)');
        $darkPhoto = $this->image('g-dip', 800, '(max-width: 860px) calc(100vw - 40px), 608px');
        $samplePhotos = array_map(fn (array $item): array => [
            ...$this->image(
                $item['name'],
                800,
                '(max-width: 860px) 46vw, 320px',
            ),
            'key' => str_replace('-', '_', $item['name']),
            'ratio' => $item['ratio'],
            'favorite' => $item['favorite'],
        ], self::SAMPLE_GRID);

        $phoneThumbs = [
            [
                ['photo' => $this->image('g-walk', 400, '150px'), 'ratio' => '1.5', 'portrait' => false],
                ['photo' => $this->image('g-hands', 400, '150px'), 'ratio' => '1.5', 'portrait' => false],
            ],
            [
                ['photo' => $this->image('photog', 400, '200px'), 'ratio' => '1.5', 'portrait' => false],
                ['photo' => $this->image('family', 320, '100px'), 'ratio' => '0.75', 'portrait' => true],
            ],
        ];

        return view('landing.show', [
            'locale' => $locale,
            'ogLocale' => Locales::og($locale),
            'canonicalUrl' => route(Locales::homeRoute($locale)),
            'switchLocaleUrl' => route(Locales::homeRoute(Locales::other($locale)), $query),
            'switchLocaleCode' => Locales::other($locale),
            'alternates' => array_map(fn (string $code): array => ['locale' => $code, 'url' => route(Locales::homeRoute($code))], Locales::all()),
            'defaultUrl' => route(Locales::homeRoute(Locales::default())),
            'ogImage' => asset('img/landing/cover-1200.webp'),
            'coverPreload' => [
                'href' => $cover['src'],
                'srcset' => $cover['srcset'],
                'sizes' => $cover['sizes'],
            ],
            'coverImage' => $cover,
            'samplePhotos' => $samplePhotos,
            'darkPhoto' => $darkPhoto,
            'phoneCover' => $this->image('family', 640, '300px'),
            'phoneThumbs' => $phoneThumbs,
            'finalPhoto' => $this->image('photog', 800, '(max-width: 860px) calc(100vw - 40px), 608px'),
            'priceFree' => Euro::format(0, $locale),
            'priceMonthly' => Euro::format($monthlyCents, $locale),
            'priceYearly' => Euro::format($yearlyCents, $locale),
            'yearlySavings' => $savingsCents > 0 ? Euro::format($savingsCents, $locale) : null,
            'freeUntil' => $this->formatDate((string) config('ftdsk.landing.free_until'), $locale),
            'creditMonths' => (int) config('ftdsk.landing.credit_months'),
            'shutdownNoticeDays' => (int) config('ftdsk.landing.shutdown_notice_days'),
            'maxUploadMb' => intdiv(Limits::forPlan(Plan::Free)->maxFileBytes(), 1024 * 1024),
            'freeQuota' => Number::fileSize((int) Limits::forPlan(Plan::Free)->quotaShownBytes()),
            'signupUrl' => $signupUrl,
            'demoUrl' => $this->nonEmpty(config('ftdsk.landing.demo_url')) ?? '#pavyzdys',
            'plusUrl' => $this->plusUrl($request, $query),
            'companyName' => $this->nonEmpty(config('ftdsk.landing.company_name')),
            'companyCode' => $this->nonEmpty(config('ftdsk.landing.company_code')),
            'contactName' => $this->nonEmpty(config('ftdsk.landing.contact_name')),
            'contactEmail' => $contactEmail,
            'contactPhone' => $phone,
            'contactPhoneHref' => $phoneDigits !== '' ? 'tel:'.$phoneDigits : null,
            'reportUrl' => Route::has('report') ? route('report') : null,
        ]);
    }

    /**
     * @return array{src: string, srcset: string, sizes: string, width: int, height: int}
     */
    private function image(string $name, int $defaultKey, string $sizes): array
    {
        $variants = self::IMAGE_VARIANTS[$name];
        [$width, $height] = $variants[$defaultKey];
        $srcset = [];

        foreach ($variants as $variantKey => [$variantWidth]) {
            $srcset[] = asset("img/landing/{$name}-{$variantKey}.webp")." {$variantWidth}w";
        }

        return [
            'src' => asset("img/landing/{$name}-{$defaultKey}.webp"),
            'srcset' => implode(', ', $srcset),
            'sizes' => $sizes,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function formatDate(string $isoDate, string $locale): string
    {
        return CarbonImmutable::parse($isoDate)->settings(['locale' => $locale])->isoFormat(Locales::dateFormat($locale));
    }

    private function nonEmpty(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * „Rinktis ftdsk+“ (Sergej, 2026-12-21): kol pirkimas išjungtas (FTDSK_BILLING_ENABLED, D-492) – mygtuko nėra;
     * prisijungusiam įrenginiui – pirkimo ekranas, kitiems – registracija.
     *
     * @param  array<string, string>  $query
     */
    private function plusUrl(Request $request, array $query): ?string
    {
        if (! config('ftdsk.billing.enabled')) {
            return null;
        }

        return DeviceCookie::device($request) !== null ? route('app.billing') : route('register', $query);
    }
}
