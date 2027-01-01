<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Funkcijų palyginimas perkėlimo puslapyje: be svetimų kainų, su tuo, ką jie turi, o mes ne, su tikrinimo data, šaltiniais
 * (rel="nofollow") ir išlyga. Eilutės tikrintos 2027-01-02 pagal pačių paslaugų svetaines.
 */
class LandingMoveCompareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.landing.enabled' => true, 'ftdsk.billing.enabled' => false, 'ftdsk.landing.compare_checked_on' => '2027-01-02']);
    }

    public function test_the_table_shows_what_each_service_has(): void
    {
        $this->assertSame([
            ['Funkcija', 'ftdsk', 'Pixieset', 'Pic-Time'],
            ['Atranka širdelėmis', '✓', '✓', '✓'],
            ['Skaidrės', '✓', '✓ (ne telefono naršyklėje)', '✓'],
            ['Galerija su slaptažodžiu ar kodu', '✓', '✓', '✓'],
            ['RAW failai', 'ftdsk+, iki 1 TB', 'Brangesniuose planuose', 'Įkeliamų formatų sąraše neminimi'],
            ['Lightroom įskiepis', 'Netrukus (ftdsk+)', '✓', '✓'],
            // Pic-Time vaizdo įrašai yra ir nemokamame plane (1 GB), todėl ne „Mokamuose planuose“.
            ['Vaizdo įrašai', '–', 'Mokamuose planuose', '✓'],
            ['Spauda ir parduotuvė', '–', '✓', '✓'],
            ['Vandens ženklai', '–', '✓', 'Mokamuose planuose'],
            ['Savo domenas', '–', 'Mokamuose planuose', 'Brangesniuose planuose'],
        ], $this->table('/perkelti-galerijas'));

        $english = $this->table('/en/move-galleries');
        $this->assertCount(10, $english);
        $this->assertSame(['Video', '–', 'On paid plans', '✓'], $english[6]);
        $this->assertSame(['Lightroom plugin', 'Coming soon (ftdsk+)', '✓', '✓'], $english[5]);
    }

    public function test_the_date_sources_and_disclaimer_are_under_the_table(): void
    {
        $this->get('/perkelti-galerijas')->assertSeeTextInOrder([
            'ftdsk, Pixieset ir Pic-Time: funkcijos', 'Tikrinta 2027-01-02 pagal pačių paslaugų svetaines.', 'Šaltiniai:',
            'ftdsk nesusijęs su Pixieset ir Pic-Time; pavadinimai priklauso jų savininkams.',
        ]);
        $this->get('/en/move-galleries')->assertSeeText('Checked on 2027-01-02 on each service’s own website.')
            ->assertSeeText('ftdsk is not affiliated with Pixieset or Pic-Time');

        $links = iterator_to_array($this->page('/perkelti-galerijas')->query("//*[@class='landing-sources']//a"), false);
        $this->assertNotEmpty($links);
        foreach ($links as $link) {
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertSame('nofollow', $link->getAttribute('rel'));
            $this->assertMatchesRegularExpression('~^https://([a-z-]+\.)?(pixieset|pic-time)\.com/~', $link->getAttribute('href'));
        }
    }

    public function test_no_foreign_prices_or_logos_appear(): void
    {
        $page = $this->page('/perkelti-galerijas');
        $this->assertCount(0, $page->query('//main//img'));
        $this->assertDoesNotMatchRegularExpression('/[€$]/u', (string) $page->evaluate('string(//main)'));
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
