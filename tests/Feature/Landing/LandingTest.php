<?php

namespace Tests\Feature\Landing;

use App\Enums\Plan;
use App\Models\Account;
use App\Providers\AppServiceProvider;
use App\Services\AlbumCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\WithoutThemeSwitch;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;
    use WithoutThemeSwitch;

    public function test_when_disabled_home_keeps_stub_with_noindex_and_en_returns_404(): void
    {
        config(['ftdsk.landing.enabled' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSeeText(__('ftdsk.home.title', [], 'lt'))
            ->assertSeeText(__('ftdsk.home.text', [], 'lt'))
            ->assertSeeInOrder(['href="'.route('register').'"', __('landing.cta.start_free', [], 'lt'), 'href="'.route('login').'"'], false)
            ->assertDontSeeText('pakvietimu')
            ->assertDontSeeText(__('landing.hero.title_line_1', [], 'lt'));

        $this->get('/en')->assertNotFound();
    }

    public function test_lt_landing_renders_meta_config_price_quota_d291_and_links(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => null,
            'ftdsk.landing.demo_url' => null,
            'ftdsk.landing.contact_phone' => null,
            'ftdsk.landing.contact_email' => 'hello@jodians.com',
            'ftdsk.landing.company_name' => 'MB Jodian',
        ]);

        $this->assertArrayNotHasKey('yearly_savings_cents', config('ftdsk.landing'));

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="lt" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.route('home.en').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.route('home').'">', false)
            ->assertSee('<link rel="preload" href="'.asset('fonts/archivo-var.woff2').'" as="font" type="font/woff2" crossorigin>', false)
            ->assertSee("19,90\u{00A0}€", false)
            ->assertSeeText('15 GB')
            ->assertSeeInOrder([
                '<h1',
                __('landing.hero.unlimited_note', [], 'lt').' <a href="'.route('legal.terms').'#4">'.__('landing.footer.terms', [], 'lt').'</a>',
                __('landing.hero.lead', [], 'lt'),
                'id="kainos"',
                __('landing.hero.unlimited_note', [], 'lt').' <a href="'.route('legal.terms').'#4">'.__('landing.footer.terms', [], 'lt').'</a>',
                __('landing.pricing.notes.lithuania_only', [], 'lt'),
                '</section>',
                '<footer',
                '<a href="'.route('legal.terms').'">'.__('landing.footer.terms', [], 'lt').'</a>',
                '<a href="'.route('legal.privacy').'">'.__('landing.footer.privacy', [], 'lt').'</a>',
                '</footer>',
            ], false)
            ->assertSee('href="'.route('home.en').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="#pavyzdys"', false)
            ->assertSeeText('RAW failų saugome tik vieną kopiją.')
            ->assertSee('mailto:hello@jodians.com', false)
            ->assertSeeText('MB Jodian')
            ->assertDontSee('tel:', false)
            ->assertDontSee('security@ftd.sk')
            ->assertDontSee('fonts.googleapis.com', false);
        $this->assertOnlyTheThemeScriptAndSwitch((string) $response->getContent());

        config(['ftdsk.landing.price_monthly_cents' => 2490]);
        $this->get('/')->assertOk()->assertSee("24,90\u{00A0}€", false);
    }

    public function test_en_landing_renders_english_locale_price_format_and_d291(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.price_monthly_cents' => 2490,
        ]);

        $response = $this->get('/en');

        $response->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('home.en').'">', false)
            ->assertSee('<link rel="alternate" hreflang="lt" href="'.route('home').'">', false)
            ->assertSeeText('€24.90')
            ->assertSeeText('15 GB')
            ->assertSeeInOrder([
                '<h1',
                __('landing.hero.unlimited_note', [], 'en').' <a href="'.route('legal.terms').'#4">'.__('landing.footer.terms', [], 'en').'</a>',
                __('landing.hero.lead', [], 'en'),
                'id="kainos"',
                __('landing.hero.unlimited_note', [], 'en').' <a href="'.route('legal.terms').'#4">'.__('landing.footer.terms', [], 'en').'</a>',
                __('landing.pricing.notes.lithuania_only', [], 'en'),
                '</section>',
                '<footer',
                '<a href="'.route('legal.terms').'">'.__('landing.footer.terms', [], 'en').'</a>',
                '<a href="'.route('legal.privacy').'">'.__('landing.footer.privacy', [], 'en').'</a>',
                '</footer>',
            ], false)
            ->assertSee('href="'.route('home').'"', false)
            ->assertSeeText(__('landing.hero.title_line_1', [], 'en'))
            ->assertSeeText('RAW files are stored as a single copy only.')
            ->assertSeeText(__('landing.nav.switch_lang', [], 'en'));
    }

    public function test_the_footer_links_to_the_report_form(): void
    {
        // D-273: maršrutas „report“ yra nuo R1 (forma /pranesti); iki tol šis testas tikrino, kad be jo nuorodos nėra.
        config(['ftdsk.landing.enabled' => true]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'href="'.route('report').'"', __('landing.footer.report', [], 'lt'), '</footer>'], false);

        $this->get('/en')
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'href="'.route('report').'"', __('landing.footer.report', [], 'en'), '</footer>'], false);
    }

    public function test_landing_ctas_link_to_registration(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => null,
        ]);

        foreach (['/' => 'lt', '/en' => 'en'] as $path => $locale) {
            $this->get($path)
                ->assertOk()
                ->assertSee('href="'.route('register').'" class="landing-btn landing-btn--primary', false)
                ->assertSeeText(__('landing.cta.start_free', [], $locale));
        }
    }

    public function test_custom_signup_demo_phone_and_empty_company_settings(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => 'https://ftd.sk/register',
            'ftdsk.landing.demo_url' => 'https://ftd.sk/demo/galerija',
            'ftdsk.landing.contact_phone' => '+370 600 00000',
            'ftdsk.landing.company_name' => '',
            'ftdsk.landing.contact_email' => '',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://ftd.sk/register"', false)
            ->assertSee('href="https://ftd.sk/demo/galerija"', false)
            ->assertSee('href="tel:+37060000000"', false)
            ->assertSeeText('+370 600 00000')
            ->assertDontSee('mailto:', false)
            ->assertDontSee('Lietuva');
    }

    public function test_l3_images_illustrations_demo_link_access_modes_and_translations(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.demo_url' => null,
        ]);

        foreach (['/', '/en'] as $path) {
            $locale = $path === '/en' ? 'en' : 'lt';
            $html = $this->get($path)->assertOk()->getContent();

            // Viršelis – og:image ir preload.
            $this->assertStringContainsString('<meta property="og:image" content="'.asset('img/landing/cover-1200.webp').'">', $html);
            $this->assertStringContainsString('<link rel="preload" as="image" href="'.asset('img/landing/cover-1200.webp').'"', $html);

            // Vienintelis <script> ir vieninteliai <button> – temos (11 ir 8 taisyklės).
            $this->assertOnlyTheThemeScriptAndSwitch((string) $html);

            // Telefono maketas turi role="img" ir aria-label, o jo viduje esantys 5 <img> dekoratyvūs (alt="").
            $phoneLabel = __('landing.features.phone_label', [], $locale);
            $this->assertStringContainsString('<div class="landing-phone" role="img" aria-label="'.$phoneLabel.'">', $html);
            $this->assertSame(1, preg_match('/<div class="landing-phone-wrap">\s*<div class="landing-phone" role="img".*?<\/div>\s*<div>/s', $html, $phoneMatch));
            preg_match_all('/<img\b[^>]*>/s', $phoneMatch[0], $phoneImgs);
            $this->assertCount(5, $phoneImgs[0]);
            foreach ($phoneImgs[0] as $phoneImg) {
                $this->assertSame(1, preg_match('/\balt=""/', $phoneImg), "Expected empty alt on phone image on {$path}: {$phoneImg}");
            }

            // Kiekvienas <img> turi alt (12 – netuščią, 5 telefono maketo ir 12 albumo ekrano – alt=""), width, height, sizes ir tikrą WebP failą.
            preg_match_all('/<img\b[^>]*>/s', $html, $imgMatches);
            $this->assertCount(29, $imgMatches[0], "Expected 29 images on {$path}");

            $nonEmptyAlts = 0;
            $emptyAlts = 0;
            foreach ($imgMatches[0] as $index => $tag) {
                $this->assertSame(1, preg_match('/\balt="([^"]*)"/', $tag, $alt), "Missing alt on {$path}: {$tag}");
                if (trim($alt[1]) === '') {
                    $emptyAlts++;
                } else {
                    $nonEmptyAlts++;
                }
                $this->assertSame(1, preg_match('/\bwidth="(\d+)"/', $tag), "Missing width on {$path}: {$tag}");
                $this->assertSame(1, preg_match('/\bheight="(\d+)"/', $tag), "Missing height on {$path}: {$tag}");
                $this->assertSame(1, preg_match('/\bsizes="([^"]+)"/', $tag), "Missing sizes on {$path}: {$tag}");
                $this->assertSame(1, preg_match('/\bsrc="([^"]+)"/', $tag, $src), "Missing src on {$path}: {$tag}");
                $this->assertSame(1, preg_match('/\bsrcset="([^"]+)"/', $tag, $srcset), "Missing srcset on {$path}: {$tag}");

                $srcPath = parse_url($src[1], PHP_URL_PATH);
                $this->assertIsString($srcPath);
                $this->assertStringStartsWith('/img/landing/', $srcPath);
                $this->assertStringEndsWith('.webp', $srcPath);
                $this->assertFileExists(public_path(ltrim($srcPath, '/')));

                foreach (explode(',', $srcset[1]) as $candidate) {
                    $url = preg_split('/\s+/', trim($candidate))[0] ?? '';
                    $candidatePath = parse_url($url, PHP_URL_PATH);
                    $this->assertIsString($candidatePath);
                    $this->assertFileExists(public_path(ltrim($candidatePath, '/')));
                }

                if ($index === 0) {
                    $this->assertStringContainsString('fetchpriority="high"', $tag);
                    $this->assertStringNotContainsString('loading="lazy"', $tag);
                } else {
                    $this->assertStringContainsString('loading="lazy"', $tag);
                }
            }
            $this->assertSame(12, $nonEmptyAlts, "Expected 12 non-empty alts on {$path}");
            $this->assertSame(17, $emptyAlts, "Expected 17 empty phone and album screen alts on {$path}");

            // Be LANDING_DEMO_URL nėra nė vieno pavyzdžio mygtuko; visi 4 prieigos režimai ir Unsplash autoriai – puslapyje.
            $this->assertStringNotContainsString('class="landing-btn landing-btn--inverted"', $html);
            $this->assertStringNotContainsString('>'.__('landing.hero.cta_secondary', [], $locale).'</a>', $html);
            $this->assertStringNotContainsString('>'.__('landing.cover.cta', [], $locale).'</a>', $html);
            foreach (__('landing.access.modes', [], $locale) as $mode) {
                $this->assertStringContainsString($mode['title'], $html);
                $this->assertStringContainsString($mode['text'], $html);
            }
            $this->assertStringContainsString(__('landing.footer.photo_credits', [], $locale), $html);
        }

        // Kai LANDING_DEMO_URL užduotas – abu mygtukai („Pavyzdinė galerija“ ir „Atidaryti galeriją“) veda į jį.
        config(['ftdsk.landing.demo_url' => 'https://ftd.sk/demo/galerija']);
        $customHtml = $this->get('/')->assertOk()->getContent();
        $this->assertSame(2, substr_count($customHtml, 'href="https://ftd.sk/demo/galerija"'));

        // LT ir EN vertimų raktų medis sutampa, o LT faile prie eilučių yra // RU: komentarai.
        /** @var array<string, mixed> $lt */
        $lt = require lang_path('lt/landing.php');
        /** @var array<string, mixed> $en */
        $en = require lang_path('en/landing.php');
        $this->assertLandingKeysMatch($lt, $en, 'landing');

        $ltSource = (string) file_get_contents(lang_path('lt/landing.php'));
        foreach (explode("\n", $ltSource) as $lineNumber => $line) {
            if (preg_match("/=>\s*'.*'/", $line) === 1) {
                $this->assertStringContainsString('// RU:', $line, 'Missing // RU: comment on lang/lt/landing.php line '.($lineNumber + 1));
            }
        }
    }

    public function test_l4_offer_trust_pricing_promises_and_no_forbidden_claims_or_external_urls(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => null,
            'ftdsk.landing.demo_url' => null,
            'ftdsk.landing.price_monthly_cents' => 1990,
            'ftdsk.landing.price_yearly_cents' => 19900,
            'ftdsk.landing.free_until' => '2028-03-31',
            'ftdsk.landing.credit_months' => 12,
            'ftdsk.landing.shutdown_notice_days' => 90,
            'ftdsk.landing.company_name' => 'MB Jodian',
            'ftdsk.landing.company_code' => null,
            'ftdsk.landing.contact_name' => null,
            'ftdsk.landing.contact_phone' => null,
            'ftdsk.landing.contact_email' => 'hello@jodians.com',
        ]);

        $cases = [
            '/' => [
                'locale' => 'lt',
                'free' => "0\u{00A0}€",
                'yearly' => "199\u{00A0}€",
                'savings' => "39,80\u{00A0}€",
                'date' => '2028 m. kovo 31 d.',
                'lightroom_note' => 'ftdsk+ · netrukus',
                'subdomain' => 'vardas.ftd.sk',
                'features_title' => 'Ką gaunate su ftdsk',
                'plus_cta' => 'Rinktis ftdsk+',
                'code_prefix' => 'Įmonės kodas',
            ],
            '/en' => [
                'locale' => 'en',
                'free' => '€0',
                'yearly' => '€199',
                'savings' => '€39.80',
                'date' => '31 March 2028',
                'lightroom_note' => 'ftdsk+ · coming soon',
                'subdomain' => 'name.ftd.sk',
                'features_title' => 'What you get with ftdsk',
                'plus_cta' => 'Choose ftdsk+',
                'code_prefix' => 'Company code',
            ],
        ];

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        foreach ($cases as $path => $expected) {
            $html = $this->get($path)->assertOk()->getContent();

            // RAW – tik trijose patvirtintose vietose (Sergej, 2026-12-30): tarifo eilutėje, pastaboje po ja ir „Dvi kopijos“
            // išlygoje (Q-129), kiekvienoje po vieną kartą. Jokio „Be ftdsk ženklo“.
            $allowedRaw = $expected['locale'] === 'lt'
                ? ['RAW failų saugome tik vieną kopiją.', 'RAW failai iki 1 TB', 'Saugome vieną RAW failų kopiją.']
                : ['RAW files are stored as a single copy only.', 'RAW files up to 1 TB', 'RAW files are stored as a single copy.'];
            // Trečia leistina vieta – DUK: visus jo klausimus ir atsakymus abiem kalbomis pažodžiui tikrina LandingFaqTest.
            $this->assertSame(1, preg_match('/<section id="klausimai".*?<\/section>/s', $html, $faq));
            $withoutFaq = str_replace($faq[0], '', $html);
            foreach ($allowedRaw as $allowed) {
                $this->assertSame(1, substr_count($withoutFaq, $allowed), $allowed);
            }
            $this->assertDoesNotMatchRegularExpression('/\braw\b/i', str_replace($allowedRaw, '', $withoutFaq));

            // Vandens ženklai minimi tik atsakyme „Ko ftdsk neturi“ – kartą; prekės ženklo pažadų nėra niekur.
            $this->assertSame(1, preg_match_all('/ženkl|watermark/iu', $faq[0]));
            $this->assertMatchesRegularExpression('/ženkl|watermark/iu', substr($faq[0], (int) strrpos($faq[0], '<details')));
            $this->assertStringNotContainsString('ženkl', mb_strtolower($withoutFaq));
            $this->assertStringNotContainsString('branding', mb_strtolower($html));
            $this->assertStringNotContainsString('watermark', mb_strtolower($withoutFaq));

            // Kainos, data, limitai, D-291 abiejose vietose ir D-279 tik galimybių tinklelyje.
            $this->assertStringContainsString($expected['free'], $html);
            $this->assertStringContainsString($expected['yearly'], $html);
            $this->assertStringContainsString($expected['savings'], $html);
            $this->assertStringContainsString($expected['date'], $html);
            $this->assertStringContainsString($expected['features_title'], $html);
            $this->assertStringContainsString($expected['lightroom_note'], $html);
            $this->assertStringContainsString($expected['subdomain'], $html);
            $this->assertStringContainsString('OVH', $html);
            $this->assertStringContainsString('Hetzner', $html);
            $this->assertStringContainsString(__('landing.trust.rows.yours.text', ['days' => 90], $expected['locale']), $html);
            $this->assertStringContainsString(__('landing.pricing.notes.migrate_text', ['months' => 12], $expected['locale']), $html);
            $this->assertStringContainsString('25 MB', $html);
            $this->assertSame(2, substr_count($html, __('landing.hero.unlimited_note', [], $expected['locale'])));

            // D-279: kainų sekcijoje Lightroom neminimas (jis tik galimybių tinklelyje).
            $this->assertSame(1, preg_match('/<section id="kainos"[^>]*>.*?<\/section>/s', $html, $pricingSection));
            $this->assertDoesNotMatchRegularExpression('/lightroom/i', $pricingSection[0]);

            // „Rinktis ftdsk+“: kol pirkimas išjungtas (numatyta), mygtuko nėra ir į paštą jis nebeveda (Sergej, 2026-12-21).
            $this->assertStringNotContainsString('subject=ftdsk%2B', $html);
            $this->assertStringNotContainsString($expected['plus_cta'], $html);

            // Tušti rekvizitai neišvedami.
            $this->assertStringNotContainsString($expected['code_prefix'], $html);
            $this->assertStringNotContainsString('href="tel:', $html);

            // Jokio išorinio adreso src/srcset/imagesrcset/href atributuose.
            preg_match_all('/\b(?:src|href)="([^"]+)"/', $html, $attrMatches);
            $urlsToCheck = $attrMatches[1];
            preg_match_all('/\b(?:srcset|imagesrcset)="([^"]+)"/', $html, $srcsetMatches);
            foreach ($srcsetMatches[1] as $srcsetValue) {
                foreach (explode(',', $srcsetValue) as $candidate) {
                    $candidateUrl = preg_split('/\s+/', trim($candidate))[0] ?? '';
                    if ($candidateUrl !== '') {
                        $urlsToCheck[] = $candidateUrl;
                    }
                }
            }
            foreach ($urlsToCheck as $url) {
                if (str_starts_with($url, '#') || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:')) {
                    continue;
                }
                $host = parse_url($url, PHP_URL_HOST);
                $this->assertTrue($host === null || $host === $appHost, "Unexpected external URL {$url} on {$path}");
            }
        }

        // Dinaminis sutaupymo skaičiavimas (12 × mėnesinė − metinė) ir neprivalomų rekvizitų išvedimas.
        config([
            'ftdsk.landing.price_monthly_cents' => 2490,
            'ftdsk.landing.price_yearly_cents' => 20000,
            'ftdsk.landing.company_code' => '300000001',
            'ftdsk.landing.contact_name' => 'Vardenis Pavardenis',
            'ftdsk.landing.contact_phone' => '+370 600 12345',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee("200\u{00A0}€", false)
            ->assertSee("98,80\u{00A0}€", false)
            ->assertSeeText('Įmonės kodas 300000001')
            ->assertSeeText('Vardenis Pavardenis')
            ->assertSee('href="tel:+37060012345"', false);

        $this->get('/en')
            ->assertOk()
            ->assertSeeText('€200')
            ->assertSeeText('€98.80')
            ->assertSeeText('Company code 300000001')
            ->assertSeeText('Vardenis Pavardenis')
            ->assertSee('href="tel:+37060012345"', false);
    }

    public function test_the_plus_button_follows_billing_and_an_empty_contact_email_blocks_boot(): void
    {
        foreach ([null, '', '   '] as $emptyEmail) {
            config([
                'ftdsk.landing.enabled' => true,
                'ftdsk.landing.signup_url' => null,
                'ftdsk.landing.contact_email' => $emptyEmail,
            ]);

            foreach (['/' => 'lt', '/en' => 'en'] as $path => $locale) {
                $html = $this->get($path)->assertOk()->getContent();
                $cta = __('landing.pricing.plus.cta', [], $locale);

                $this->assertStringNotContainsString($cta, $html);
                $this->assertSame(1, preg_match('/<section id="kainos"[^>]*>.*?<\/section>/s', $html, $pricingSection));
                $this->assertSame(2, substr_count($pricingSection[0], 'landing-plan__cta'));
                $this->assertStringNotContainsString('mailto:', $pricingSection[0]);
                $this->assertStringNotContainsString('href="'.route('login').'"', $pricingSection[0]);

                // ftdsk+ kortelėje – tik registracijos mygtukas ir eilutė, nuo kada bus galima pirkti.
                preg_match_all('/<div class="landing-plan">.*?<\/ul>\s*(.*?)\s*<\/div>/s', $pricingSection[0], $planMatches);
                $this->assertCount(2, $planMatches[1]);
                $this->assertSame(1, substr_count($planMatches[1][1], '<a '));
                $this->assertStringContainsString('<a href="'.route('register').'" class="landing-btn landing-btn--primary landing-plan__cta">'.__('landing.cta.start_free', [], $locale).'</a>', $planMatches[1][1]);
            }

            // Net ir kai LANDING_SIGNUP_URL nurodytas, #kainos sekcijoje nėra nuorodos į /login.
            config(['ftdsk.landing.signup_url' => 'https://ftd.sk/register']);
            $customHtml = $this->get('/')->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<section id="kainos"[^>]*>.*?<\/section>/s', $customHtml, $customPricing));
            $this->assertStringNotContainsString('href="'.route('login').'"', $customPricing[0]);
            $this->assertSame(2, substr_count($customPricing[0], 'href="https://ftd.sk/register"'));
            $this->assertSame(2, substr_count($customPricing[0], 'landing-plan__cta'));
        }

        // Mygtukas priklauso nuo pirkimo, ne nuo el. pašto (Sergej, 2026-12-21): išjungtas – nėra; įjungtas – svečiui
        // registracija, prisijungusiam įrenginiui – pirkimo ekranas.
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.contact_email' => 'hello@jodians.com',
            'ftdsk.billing.enabled' => false,
        ]);
        $this->get('/')->assertOk()->assertDontSee(__('landing.pricing.plus.cta', [], 'lt'));

        config(['ftdsk.billing.enabled' => true]);
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('register').'" class="landing-btn landing-btn--primary landing-plan__cta">'.__('landing.pricing.plus.cta', [], 'lt').'</a>', false);
        $this->asDevice($this->signIn())->get('/')
            ->assertOk()
            ->assertSee('href="'.route('app.billing').'" class="landing-btn landing-btn--primary landing-plan__cta">'.__('landing.pricing.plus.cta', [], 'lt').'</a>', false);
        config(['ftdsk.billing.enabled' => false]);

        // Konfigūracijos patikra paleidžiant programą (D-322).
        foreach ([null, '', '   '] as $emptyEmail) {
            config([
                'ftdsk.landing.enabled' => true,
                'ftdsk.landing.contact_email' => $emptyEmail,
            ]);

            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail('Expected InvalidArgumentException when LANDING_ENABLED=true and contact_email is empty.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('LANDING_CONTACT_EMAIL', $e->getMessage());
            }
        }

        foreach ([
            ['enabled' => false, 'email' => null],
            ['enabled' => false, 'email' => 'hello@jodians.com'],
            ['enabled' => true, 'email' => 'hello@jodians.com'],
        ] as $valid) {
            config([
                'ftdsk.landing.enabled' => $valid['enabled'],
                'ftdsk.landing.contact_email' => $valid['email'],
            ]);

            (new AppServiceProvider($this->app))->boot();
            $this->addToAssertionCount(1);
        }
    }

    /**
     * @param  array<string|int, mixed>  $expected
     * @param  array<string|int, mixed>  $actual
     */
    private function assertLandingKeysMatch(array $expected, array $actual, string $prefix): void
    {
        $expectedKeys = array_keys($expected);
        $actualKeys = array_keys($actual);
        sort($expectedKeys);
        sort($actualKeys);
        $this->assertSame($expectedKeys, $actualKeys, "Key mismatch at {$prefix}");

        foreach ($expected as $key => $value) {
            $path = "{$prefix}.{$key}";
            if (is_array($value)) {
                $this->assertIsArray($actual[$key], "Expected array at {$path}");
                $this->assertLandingKeysMatch($value, $actual[$key], $path);

                continue;
            }
            $this->assertIsString($value);
            $this->assertIsString($actual[$key]);
            $this->assertNotSame('', trim($actual[$key]));
        }
    }

    /** Vienas <script src> be kodo viduje, vienas JSON-LD blokas ir du mygtukai, abu temos perjungiklyje; daugiau scenarijų ir mygtukų nėra. */
    private function assertOnlyTheThemeScriptAndSwitch(string $html): void
    {
        // Vienintelis vykdomas scenarijus; greta – tik vienas JSON-LD duomenų blokas.
        $this->assertSame(2, substr_count($html, '<script'));
        $this->assertSame(1, substr_count($html, '<script type="application/ld+json">'));
        $this->assertStringContainsString('<script src="'.asset('js/theme.js').'"></script>', $html);
        $this->assertSame(2, substr_count($html, '<button'));
        $this->assertSame(0, substr_count($this->withoutThemeSwitch($html), '<button'));
    }

    public function test_two_segment_gallery_routes_are_not_affected(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        $account = new Account(['plan' => Plan::Free]);
        $account->slug = 'jonas';
        $account->email = 'jonas@example.com';
        $account->save();
        $album = app(AlbumCreator::class)->createDraft($account, 'Vestuvės');
        $album->forceFill(['published_at' => now()])->save();

        $this->get(route('gallery.show', ['photographer' => $account->slug, 'gallery' => $album->slug]))
            ->assertOk()
            ->assertSeeText('Vestuvės');

        $this->get('/en/'.$album->slug)->assertNotFound();
    }
}
