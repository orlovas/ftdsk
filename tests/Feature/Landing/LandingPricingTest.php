<?php

namespace Tests\Feature\Landing;

use App\Support\Subdomains;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /kainos ir /en/pricing: planų lentelė, ftdsk+ pabaiga, ko nėra; skaičiai – iš config, bendros dalys – su pradiniu. */
class LandingPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.landing.enabled' => true, 'ftdsk.landing.plus_from' => '2027-03', 'ftdsk.billing.enabled' => false]);
    }

    public function test_the_page_exists_only_while_the_landing_is_on(): void
    {
        foreach (['/kainos', '/en/pricing'] as $path) {
            $this->get($path)->assertOk();
        }

        config(['ftdsk.landing.enabled' => false]);

        foreach (['/kainos', '/en/pricing'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_the_table_compares_both_plans_row_by_row(): void
    {
        $this->assertSame([
            ['', 'Nemokamai', 'ftdsk+'],
            ['Kaina per mėnesį', '0 €', '19,90 €'],
            ['Kaina per metus', '0 €', '199 € (sutaupote 39,80 €)'],
            ['Vieta nuotraukoms', '15 GB', 'Neribota klientams perduodamoms nuotraukoms'],
            ['RAW failai', '–', 'Iki 1 TB, viena kopija'],
            ['Albumai', 'Neriboti', 'Neriboti'],
            ['Prijungti įrenginiai', 'Iki 3', 'Neribotai'],
            ['Galerijos adresas vardas.ftd.sk', '✓', '✓'],
            ['Širdelės ir atsirinkimas', '✓', '✓'],
            ['Skaidrės', '✓', '✓'],
            ['Atsisiuntimas su PIN kodu', '✓', '✓'],
            ['Dvi originalų kopijos ES', '✓', '✓'],
            ['Įkėlimas per naršyklę', '✓', '✓'],
        ], $this->table('/kainos'));

        $english = $this->table('/en/pricing');
        $this->assertCount(13, $english);
        $this->assertSame(['Price per year', '€0', '€199 (save €39.80)'], $english[2]);
        $this->assertSame(['RAW files', '–', 'Up to 1 TB, single copy'], $english[4]);
    }

    public function test_the_blocks_under_the_table_say_what_the_terms_say(): void
    {
        $this->get('/kainos')->assertSeeTextInOrder([
            'Du planai: nemokamas ir ftdsk+. Kainos galutinės – MB Jodian nėra PVM mokėtoja.',
            'Jau mokate Pixieset ar Pic-Time?', 'Įskaitysime iki 12 pilnų mėnesių', 'nesumuojama su pakvietimo sąlygomis.',
            'Kai ftdsk+ baigiasi', 'RAW failus saugome dar 90 dienų ir ištriname, įspėję likus 30 ir 7 dienoms.',
            'Praėjus 90 dienų galime ištrinti nuotraukas, kurios viršija 15 GB.',
            'Ko ftdsk neturi', 'Vaizdo įrašų, nuotraukų spaudos, parduotuvės, vandens ženklų ir savo domeno prijungimo.',
            'Kas gali pirkti', 'Lietuvos adresu registruotiems pirkėjams. Nemokamas planas – visiems.',
        ]);
        $this->get('/en/pricing')->assertSeeTextInOrder([
            'Prices are final', 'We credit up to 12 full months', 'When ftdsk+ ends',
            'We keep RAW files for another 90 days and then delete them, with warnings 30 and 7 days before.',
            'After 90 days we may delete photos above 15 GB.', 'What ftdsk does not have', 'buyers with a Lithuanian address',
        ]);
    }

    public function test_the_numbers_come_from_the_configuration(): void
    {
        config(['ftdsk.landing.price_monthly_cents' => 2990, 'ftdsk.landing.price_yearly_cents' => 29900, 'ftdsk.landing.credit_months' => 6, 'ftdsk.device.max_per_account' => 5]);

        $table = $this->table('/kainos');
        $this->assertSame(['Kaina per mėnesį', '0 €', '29,90 €'], $table[1]);
        $this->assertSame(['Prijungti įrenginiai', 'Iki 5', 'Neribotai'], $table[6]);
        $this->get('/kainos')->assertSeeText('iki 6 pilnų mėnesių');
    }

    public function test_the_buttons_follow_billing_like_on_the_home_page(): void
    {
        $this->get('/kainos?ref=abc123')->assertSee(route('register', ['ref' => 'abc123']), false)
            ->assertSeeText('ftdsk+ bus galima įsigyti nuo 2027 m. kovo.')->assertDontSeeText('Rinktis ftdsk+');

        config(['ftdsk.billing.enabled' => true]);

        $this->get('/kainos')->assertSeeText('Rinktis ftdsk+')->assertDontSeeText('bus galima įsigyti');
    }

    public function test_the_head_names_this_page_and_its_other_language(): void
    {
        $this->get('/kainos')
            ->assertSee('<title>Kainos – ftdsk</title>', false)
            ->assertSee('<link rel="canonical" href="'.route('pricing').'">', false)
            ->assertSee('hreflang="en" href="'.route('pricing.en').'"', false)
            ->assertDontSee('noindex', false);
        $this->get('/en/pricing')->assertSee('<title>Pricing – ftdsk</title>', false);
        $this->get('/sitemap.xml')->assertSee(route('pricing'), false)->assertSee(route('pricing.en'), false);
    }

    public function test_the_home_page_menu_the_prices_and_the_footer_lead_here(): void
    {
        foreach (['/' => route('pricing'), '/en' => route('pricing.en')] as $path => $url) {
            $page = $this->page($path);
            foreach (["//nav[@class='landing-nav']", "//section[@id='kainos']", '//footer'] as $place) {
                $this->assertGreaterThan(0, $page->query($place."//a[@href='".$url."']")?->length, $path.' '.$place);
            }
        }

        // Iš kainų puslapio meniu grįžta į pradinio puslapio vietas.
        $page = $this->page('/kainos');
        $this->assertCount(1, $page->query("//nav[@class='landing-nav']/a[@href='".route('home')."#pavyzdys']"));
    }

    public function test_the_limits_and_days_come_from_the_configuration_too(): void
    {
        config([
            'ftdsk.quota.free_bytes' => 7 * 1024 ** 3, 'ftdsk.raw.quota_bytes' => 3 * 1024 ** 4, 'ftdsk.raw.erase_after_days' => 60,
            'ftdsk.raw.erase_notice_days' => [20, 4], 'ftdsk.landing.plus_end_keep_days' => 45, 'ftdsk.landing.price_yearly_cents' => 23880,
        ]);

        $table = $this->table('/kainos');
        // Kai metinė kaina nieko nesutaupo, apie sutaupymą nerašoma.
        $this->assertSame(['Kaina per metus', '0 €', '238,80 €'], $table[2]);
        $this->assertSame('7 GB', $table[3][1]);
        $this->assertSame('Iki 3 TB, viena kopija', $table[4][2]);
        $this->get('/kainos')->assertSeeText('dar 60 dienų ir ištriname, įspėję likus 20 ir 4 dienoms.')
            ->assertSeeText('Praėjus 45 dienų galime ištrinti nuotraukas, kurios viršija 7 GB.');
    }

    public function test_the_referral_code_stays_on_the_way_between_the_pages(): void
    {
        $page = $this->page('/kainos?ref=abc123');
        foreach ([route('home', ['ref' => 'abc123']), route('home', ['ref' => 'abc123']).'#galimybes', route('pricing.en', ['ref' => 'abc123'])] as $url) {
            $this->assertGreaterThan(0, $page->query("//header//a[@href='".$url."']")?->length, $url);
        }
        $this->assertGreaterThan(0, $this->page('/en?ref=abc123')->query("//section[@id='kainos']//a[@href='".route('pricing.en', ['ref' => 'abc123'])."']")?->length);
    }

    public function test_a_photographers_subdomain_has_no_pricing_page(): void
    {
        config(['ftdsk.subdomains.root' => 'ftd.example']);

        $this->assertNotSame('', Subdomains::root());
        $this->get('http://jonas.ftd.example/kainos')->assertNotFound();
    }

    /** @return list<list<string>> */
    private function table(string $path): array
    {
        $rows = [];
        foreach ($this->page($path)->query('//main//table//tr') as $row) {
            $cells = [];
            foreach ($row->childNodes as $cell) {
                if (in_array($cell->nodeName, ['td', 'th'], true)) {
                    $cells[] = trim((string) preg_replace('/[\s\x{00a0}]+/u', ' ', $cell->textContent));
                }
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    private function page(string $path): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get($path)->assertOk()->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }
}
