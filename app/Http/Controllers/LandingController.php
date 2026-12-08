<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;

/**
 * Viešas pradinis puslapis ftd.sk (D-247): kol vėliava išjungta, „/“ rodo esamą užsklandą, o „/en“ – 404.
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

    /**
     * Lietuviški mėnesių kilmininkai datos formatui „2028 m. kovo 31 d.“.
     *
     * @var array<int, string>
     */
    private const LT_MONTHS_GENITIVE = [
        1 => 'sausio',
        2 => 'vasario',
        3 => 'kovo',
        4 => 'balandžio',
        5 => 'gegužės',
        6 => 'birželio',
        7 => 'liepos',
        8 => 'rugpjūčio',
        9 => 'rugsėjo',
        10 => 'spalio',
        11 => 'lapkričio',
        12 => 'gruodžio',
    ];

    /**
     * Pavyzdinės galerijos eilės: [failo vardas, proporcija --a, ar pažymėta širdele].
     *
     * @var list<array{name: string, ratio: string, favorite: bool}>
     */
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

    public function show(string $locale): View
    {
        if (! config('ftdsk.landing.enabled')) {
            if ($locale === 'en') {
                abort(404);
            }

            return view('home');
        }

        App::setLocale($locale);

        $monthlyCents = (int) config('ftdsk.landing.price_monthly_cents');
        $yearlyCents = (int) config('ftdsk.landing.price_yearly_cents');
        $savingsCents = 12 * $monthlyCents - $yearlyCents;

        $signupUrl = $this->nonEmpty(config('ftdsk.landing.signup_url')) ?? route('login');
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
                ['photo' => $this->image('g-walk', 400, '150px'), 'ratio' => '1.5', 'key' => 'g_walk', 'portrait' => false],
                ['photo' => $this->image('g-hands', 400, '150px'), 'ratio' => '1.5', 'key' => 'g_hands', 'portrait' => false],
            ],
            [
                ['photo' => $this->image('photog', 400, '200px'), 'ratio' => '1.5', 'key' => 'photog', 'portrait' => false],
                ['photo' => $this->image('family', 320, '100px'), 'ratio' => '0.75', 'key' => 'family', 'portrait' => true],
            ],
        ];

        return view('landing.show', [
            'locale' => $locale,
            'ogLocale' => $locale === 'en' ? 'en_US' : 'lt_LT',
            'canonicalUrl' => route($locale === 'en' ? 'home.en' : 'home'),
            'switchLocaleUrl' => route($locale === 'en' ? 'home' : 'home.en'),
            'switchLocaleCode' => $locale === 'en' ? 'lt' : 'en',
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
            'priceFree' => $this->formatPrice(0, $locale),
            'priceMonthly' => $this->formatPrice($monthlyCents, $locale),
            'priceYearly' => $this->formatPrice($yearlyCents, $locale),
            'yearlySavings' => $savingsCents > 0 ? $this->formatPrice($savingsCents, $locale) : null,
            'freeUntil' => $this->formatDate((string) config('ftdsk.landing.free_until'), $locale),
            'creditMonths' => (int) config('ftdsk.landing.credit_months'),
            'shutdownNoticeDays' => (int) config('ftdsk.landing.shutdown_notice_days'),
            'maxUploadMb' => intdiv((int) config('ftdsk.upload.max_file_bytes'), 1024 * 1024),
            'freeQuota' => Number::fileSize((int) config('ftdsk.quota.free_bytes')),
            'signupUrl' => $signupUrl,
            'demoUrl' => $this->nonEmpty(config('ftdsk.landing.demo_url')) ?? '#pavyzdys',
            'plusUrl' => $contactEmail !== null ? 'mailto:'.$contactEmail.'?subject=ftdsk%2B' : $signupUrl,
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

    private function formatPrice(int $cents, string $locale): string
    {
        $amount = $cents % 100 === 0
            ? (string) intdiv($cents, 100)
            : number_format($cents / 100, 2, $locale === 'en' ? '.' : ',', '');

        return $locale === 'en' ? '€'.$amount : $amount."\u{00A0}€";
    }

    private function formatDate(string $isoDate, string $locale): string
    {
        $date = CarbonImmutable::parse($isoDate);

        if ($locale === 'en') {
            return $date->format('j F Y');
        }

        $month = self::LT_MONTHS_GENITIVE[(int) $date->format('n')];

        return sprintf('%s m. %s %s d.', $date->format('Y'), $month, $date->format('j'));
    }

    private function nonEmpty(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
