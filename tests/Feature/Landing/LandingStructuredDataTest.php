<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JSON-LD viešuose puslapiuose: vienas blokas puslapyje, kainos iš config, rekvizitai tik iš aplinkos, jokių įvertinimų.
 * Kiekvienas puslapis ir kalba turi savo antraštę ir aprašymą.
 */
class LandingStructuredDataTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/en', '/kainos', '/en/pricing', '/perkelti-galerijas', '/en/move-galleries'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.billing.enabled' => false,
            'ftdsk.landing.price_monthly_cents' => 900,
            'ftdsk.landing.price_yearly_cents' => 9000,
            'ftdsk.landing.plus_from' => '2027-05',
            'ftdsk.landing.company_name' => 'MB Pavyzdys',
            'ftdsk.landing.company_code' => null,
            'ftdsk.landing.company_address' => null,
            'ftdsk.landing.contact_email' => 'labas@example.test',
        ]);
    }

    public function test_every_public_page_has_one_block_with_the_three_things(): void
    {
        foreach (self::PAGES as $path) {
            $graph = $this->graph($path);

            $this->assertSame(['Organization', 'WebSite', 'SoftwareApplication'], array_column($graph, '@type'), $path);
            $this->assertSame('MB Pavyzdys', $graph[0]['name']);
            $this->assertSame('labas@example.test', $graph[0]['email']);
            $this->assertArrayNotHasKey('identifier', $graph[0]);
            $this->assertArrayNotHasKey('address', $graph[0]);
            $this->assertSame($graph[0]['@id'], $graph[1]['publisher']['@id']);
            $this->assertSame(route('home'), $graph[1]['url']);
        }
    }

    public function test_company_details_appear_only_when_set(): void
    {
        config(['ftdsk.landing.company_code' => '123456789', 'ftdsk.landing.company_address' => 'Gatvė 1, Vilnius </script>']);

        $organization = $this->graph('/')[0];

        $this->assertSame('123456789', $organization['identifier']);
        $this->assertSame('Gatvė 1, Vilnius </script>', $organization['address']);
    }

    public function test_prices_come_from_config_and_unopened_payments_carry_their_start(): void
    {
        $offers = $this->graph('/kainos')[2]['offers'];

        $this->assertSame(['0.00', '9.00', '90.00'], array_column($offers, 'price'));
        $this->assertSame(['EUR', 'EUR', 'EUR'], array_column($offers, 'priceCurrency'));
        $this->assertSame([null, 'MON', 'ANN'], array_map(fn (array $offer) => $offer['priceSpecification']['unitCode'] ?? null, $offers));
        $this->assertSame([null, '2027-05-01', '2027-05-01'], array_map(fn (array $offer) => $offer['availabilityStarts'] ?? null, $offers));

        config(['ftdsk.billing.enabled' => true]);
        $this->assertSame([], array_column($this->graph('/kainos')[2]['offers'], 'availabilityStarts'));
    }

    public function test_offers_are_named_as_on_the_page(): void
    {
        foreach (['/kainos' => 'lt', '/en/pricing' => 'en'] as $path => $locale) {
            $free = __('landing.pricing.free.name', [], $locale);
            $plus = __('landing.pricing.plus.name', [], $locale);

            $this->assertSame([$free, $plus, $plus], array_column($this->graph($path)[2]['offers'], 'name'), $path);
        }
    }

    public function test_the_company_is_named_in_the_footer_and_not_only_in_the_data(): void
    {
        $this->assertStringContainsString('MB Pavyzdys', (string) $this->page('/')->query('//footer')->item(0)?->textContent);
    }

    public function test_values_of_only_spaces_are_left_out_like_on_the_page(): void
    {
        config(['ftdsk.landing.company_name' => '  ', 'ftdsk.landing.company_code' => '  ']);

        $graph = $this->graph('/');

        $this->assertSame(['WebSite', 'SoftwareApplication'], array_column($graph, '@type'));
        $this->assertArrayNotHasKey('publisher', $graph[0]);
    }

    public function test_no_ratings_or_reviews(): void
    {
        $this->assertDoesNotMatchRegularExpression('/aggregateRating|review|ratingValue/i', (string) json_encode($this->graph('/')));
    }

    public function test_each_page_and_language_has_its_own_title_and_description(): void
    {
        $titles = $descriptions = [];

        foreach (self::PAGES as $path) {
            $page = $this->page($path);
            $titles[] = $page->query('//title')->item(0)->textContent;
            $descriptions[] = $page->query("//meta[@name='description']")->item(0)->getAttribute('content');
        }

        $this->assertSame($titles, array_values(array_unique($titles)));
        $this->assertSame($descriptions, array_values(array_unique($descriptions)));
    }

    /** @return list<array<string, mixed>> */
    private function graph(string $path): array
    {
        $blocks = $this->page($path)->query("//script[@type='application/ld+json']");
        $this->assertCount(1, $blocks, $path);
        $data = json_decode($blocks->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $data['@context']);

        return $data['@graph'];
    }

    private function page(string $path): DOMXPath
    {
        $document = new DOMDocument;
        $html = $this->get($path)->assertOk()->getContent();
        @$document->loadHTML('<?xml encoding="utf-8">'.$html, LIBXML_NOERROR);

        return new DOMXPath($document);
    }
}
