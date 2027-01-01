<?php

namespace App\Http\Controllers;

use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Support\CoverFrame;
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

    /** Pavyzdinio albumo fotosesijos data: galerijos juostoje ir albumo ekrane. */
    private const SAMPLE_SHOT_ON = '2026-06-14';

    /** Telefono maketo galerija: fotografavimo data ir nuotraukų skaičius ant viršelio, kaip tikroje. */
    private const PHONE_SHOT_ON = '2026-09-12';

    private const PHONE_PHOTOS = 86;

    /**
     * Albumo ekrano skyriai (vertimų raktas => kiek nuotraukų ir kelios pirmosios: failas, numeris, svečių širdelės).
     * Skaičių suma – visas pavyzdinis albumas.
     */
    private const ALBUM_SECTIONS = [
        'ceremony' => ['count' => 148, 'photos' => [['g-hands', 101, 0], ['g-walk', 108, 1], ['g-dip', 112, 2], ['g-champ', 119, 1], ['cliff', 127, 0], ['photog', 133, 0]]],
        'party' => ['count' => 164, 'photos' => [['cover', 241, 2], ['g-table', 246, 1], ['g-lift', 252, 1], ['g-shoe', 260, 0], ['g-confetti', 268, 0]]],
    ];

    private const ALBUM_GUESTS = [
        ['email' => 'ruta@example.com', 'count' => 24, 'submitted' => '2026-06-20 19:05'],
        ['email' => 'mama@example.com', 'count' => 9, 'submitted' => null],
    ];

    public function show(Request $request, string $locale): View
    {
        if (! config('ftdsk.landing.enabled')) {
            // Kol pradinis puslapis neįjungtas, yra tik numatytosios kalbos senas puslapis.
            abort_unless($locale === Locales::default(), 404);

            return view('home');
        }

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

        $phoneCover = $this->image('family', 640, '300px');
        $page = $this->page($request, $locale, 'home');

        return view('landing.show', [
            ...$page,
            'metaTitle' => __('landing.meta.title'),
            'metaDescription' => __('landing.meta.description', ['price' => $page['priceMonthly']]),
            'photoCredits' => true,
            'coverPreload' => [
                'href' => $cover['src'],
                'srcset' => $cover['srcset'],
                'sizes' => $cover['sizes'],
            ],
            'coverImage' => $cover,
            'samplePhotos' => $samplePhotos,
            'sampleShotOn' => self::SAMPLE_SHOT_ON,
            'sampleTotal' => array_sum(array_column(self::ALBUM_SECTIONS, 'count')),
            'albumSections' => $this->albumSections(),
            'albumGuests' => self::ALBUM_GUESTS,
            'albumRow' => (int) config('ftdsk.album_screen.row'),
            'albumRowPhone' => (int) config('ftdsk.album_screen.row_phone'),
            'darkPhoto' => $darkPhoto,
            'coverView' => CoverFrame::defaultPhoneMode($cover['width'], $cover['height']),
            'phoneCover' => $phoneCover,
            'phoneView' => CoverFrame::defaultPhoneMode($phoneCover['width'], $phoneCover['height']),
            'phoneShotOn' => self::PHONE_SHOT_ON,
            'phonePhotos' => self::PHONE_PHOTOS,
            'phoneThumbs' => $phoneThumbs,
            'finalPhoto' => $this->image('photog', 800, '(max-width: 860px) calc(100vw - 40px), 608px'),
            'shutdownNoticeDays' => (int) config('ftdsk.landing.shutdown_notice_days'),
            'maxUploadMb' => intdiv(Limits::forPlan(Plan::Free)->maxFileBytes(), 1024 * 1024),
            // Kol pavyzdinės galerijos nėra, jos mygtukų irgi nėra (Sergej, 2026-12-25).
            'demoUrl' => $this->nonEmpty(config('ftdsk.landing.demo_url')),
            'demos' => $this->demos(),
        ]);
    }

    /**
     * Blokas „Pavyzdinės galerijos“: vestuvės ir kiti užduoti pavyzdžiai. Vien vestuvių nerodomas – į jas jau veda mygtukai.
     *
     * @return array<string, string>
     */
    private function demos(): array
    {
        $others = array_filter(array_map($this->nonEmpty(...), (array) config('ftdsk.landing.demo_urls')));
        $wedding = $this->nonEmpty(config('ftdsk.landing.demo_url'));

        return $others === [] ? [] : array_filter(['wedding' => $wedding]) + $others;
    }

    /** „/kainos“: planų palyginimas. Kol pradinis puslapis išjungtas, jo nėra. */
    public function pricing(Request $request, string $locale): View
    {
        abort_unless((bool) config('ftdsk.landing.enabled'), 404);

        return view('landing.pricing', [
            ...$this->page($request, $locale, 'pricing'),
            'metaTitle' => __('landing.pricing_page.title').' – '.__('ftdsk.brand'),
            'metaDescription' => __('landing.pricing_page.lead', ['company' => $this->nonEmpty(config('ftdsk.landing.company_name'))]),
        ]);
    }

    /** „/perkelti-galerijas“: kaip pereiti iš kitos paslaugos. Perkeliama rankiniu būdu (D-280), todėl veiksmas – laiškas. */
    public function move(Request $request, string $locale): View
    {
        abort_unless((bool) config('ftdsk.landing.enabled'), 404);

        return view('landing.move', [
            ...$this->page($request, $locale, 'move'),
            'metaTitle' => __('landing.move.title').' – '.__('ftdsk.brand'),
            'metaDescription' => __('landing.move.lead'),
            'checkedOn' => (string) config('ftdsk.landing.compare_checked_on'),
            'sources' => (array) config('ftdsk.landing.compare_sources'),
        ]);
    }

    /**
     * Tai, kas bendra visiems viešiems puslapiams: adresai kalbomis, kainos ir ribos, registracija, poraštė.
     *
     * @return array<string, mixed>
     */
    private function page(Request $request, string $locale, string $page): array
    {
        $monthlyCents = (int) config('ftdsk.landing.price_monthly_cents');
        $yearlyCents = (int) config('ftdsk.landing.price_yearly_cents');
        $savingsCents = 12 * $monthlyCents - $yearlyCents;

        // Rekomendacijos kodas („ref“) lieka visose nuorodose į registraciją, kitus viešus puslapius ir kitoje kalboje;
        // kanoniniame adrese jo nėra.
        $ref = Referral::code($request->query('ref'));
        $query = $ref === null ? [] : ['ref' => $ref];
        $phone = $this->nonEmpty(config('ftdsk.landing.contact_phone'));
        $phoneDigits = $phone === null ? '' : (preg_replace('/[^\d+]/', '', $phone) ?? '');
        $urls = Locales::pageUrls($page);
        $numbers = $this->numbers();

        return [
            'locale' => $locale,
            'ogLocale' => Locales::og($locale),
            'canonicalUrl' => $urls[$locale],
            'switchLocaleUrl' => route(Locales::pageRoute($page, Locales::other($locale)), $query),
            'switchLocaleCode' => Locales::other($locale),
            'alternates' => array_map(fn (string $code, string $url): array => ['locale' => $code, 'url' => $url], array_keys($urls), $urls),
            'defaultUrl' => $urls[Locales::default()],
            'ogImage' => asset('img/landing/cover-1200.webp'),
            'homeUrl' => route(Locales::homeRoute($locale), $query),
            // Pradiniame puslapyje meniu veda į jo vietas, kituose – į tas pačias vietas pradiniame.
            'anchorBase' => $page === 'home' ? '' : route(Locales::homeRoute($locale), $query),
            'pricingUrl' => route(Locales::pageRoute('pricing', $locale), $query),
            'moveUrl' => route(Locales::pageRoute('move', $locale), $query),
            'priceFree' => Euro::format(0, $locale),
            'priceMonthly' => Euro::format($monthlyCents, $locale),
            'priceYearly' => Euro::format($yearlyCents, $locale),
            'yearlySavings' => $savingsCents > 0 ? Euro::format($savingsCents, $locale) : null,
            'freeUntil' => $this->formatDate((string) config('ftdsk.landing.free_until'), $locale),
            'creditMonths' => $numbers['months'],
            'freeQuota' => $numbers['free'],
            'rawQuota' => $numbers['raw_total'],
            'plusEndDays' => $numbers['days'],
            'plusFrom' => $this->monthAndYear((string) config('ftdsk.landing.plus_from'), $locale),
            'numbers' => $numbers,
            'signupUrl' => $this->nonEmpty(config('ftdsk.landing.signup_url')) ?? route('register', $query),
            'plusUrl' => $this->plusUrl($request, $query),
            'companyName' => $this->nonEmpty(config('ftdsk.landing.company_name')),
            'companyCode' => $this->nonEmpty(config('ftdsk.landing.company_code')),
            'contactName' => $this->nonEmpty(config('ftdsk.landing.contact_name')),
            'contactEmail' => $this->nonEmpty(config('ftdsk.landing.contact_email')),
            'contactPhone' => $phone,
            'contactPhoneHref' => $phoneDigits !== '' ? 'tel:'.$phoneDigits : null,
            'reportUrl' => Route::has('report') ? route('report') : null,
        ];
    }

    /**
     * @return array<string, array{count: int, tiles: list<array{image: array{src: string, srcset: string, sizes: string, width: int, height: int}, ratio: float, file: string, hearts: int, cover: bool}>}>
     */
    private function albumSections(): array
    {
        $sections = [];

        foreach (self::ALBUM_SECTIONS as $key => $section) {
            $tiles = [];
            foreach ($section['photos'] as [$name, $number, $hearts]) {
                $image = $this->image($name, $name === 'cover' ? 640 : 400, '(max-width: 860px) 46vw, 240px');
                $tiles[] = [
                    'image' => $image,
                    'ratio' => round($image['width'] / $image['height'], 3),
                    'file' => sprintf('RM_%04d.jpg', $number),
                    'hearts' => $hearts,
                    'cover' => $name === 'cover',
                ];
            }
            $sections[$key] = ['count' => $section['count'], 'tiles' => $tiles];
        }

        return $sections;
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

    /**
     * Skaičiai DUK atsakymams ir kainų puslapiui iš config: ribos – tos pačios, pagal kurias veikia programa; įskaitomi
     * mėnesiai ir dienos po ftdsk+ pabaigos – tik pažadas šiuose puslapiuose ir sąlygose.
     *
     * @return array<string, int|string>
     */
    private function numbers(): array
    {
        $free = Limits::forPlan(Plan::Free);
        [$firstNotice, $lastNotice] = (array) config('ftdsk.raw.erase_notice_days');

        return [
            'free' => Number::fileSize((int) $free->quotaShownBytes()),
            'devices' => $free->maxDevices(),
            'size' => Number::fileSize($free->maxFileBytes()),
            'months' => (int) config('ftdsk.landing.credit_months'),
            'days' => (int) config('ftdsk.landing.plus_end_keep_days'),
            'raw_days' => (int) config('ftdsk.raw.erase_after_days'),
            'notice_first' => (int) $firstNotice,
            'notice_last' => (int) $lastNotice,
            'raw_each' => Number::fileSize((int) config('ftdsk.raw.file_bytes')),
            'raw_total' => Number::fileSize(Limits::forPlan(Plan::Plus)->rawQuotaBytes()),
            'import_days' => (int) config('ftdsk.landing.import_days'),
            'import' => Number::fileSize((int) config('ftdsk.landing.import_bytes')),
        ];
    }

    /**
     * Mėnuo tokia forma, kokios reikia po skaičiaus („kovo“, ne „kovas“).
     *
     * @return array{month: string, year: int}
     */
    private function monthAndYear(string $isoMonth, string $locale): array
    {
        $date = CarbonImmutable::parse($isoMonth.'-01')->settings(['locale' => $locale]);

        return ['month' => $date->getTranslatedMonthName('D MMMM'), 'year' => $date->year];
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
