<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** „Dažni klausimai“: 8 klausimai ant <details> be JS, tekstai patvirtinti 2026-12-30, skaičiai – iš config. */
class LandingFaqTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.landing.enabled' => true, 'ftdsk.landing.plus_from' => '2027-03', 'ftdsk.billing.enabled' => false]);
    }

    public function test_eight_questions_follow_the_prices_and_only_the_first_is_open(): void
    {
        foreach (['/' => 'Dažni klausimai', '/en' => 'Questions and answers'] as $path => $title) {
            $page = $this->page($path);

            $this->assertSame($title, trim((string) $page->evaluate("string(//section[@id='klausimai']/h2)")));
            $this->assertCount(1, $page->query("//section[@id='kainos']/following-sibling::*[1][@id='klausimai']"));

            $items = iterator_to_array($page->query("//section[@id='klausimai']//details"), false);
            $this->assertCount(8, $items);
            $this->assertSame([true, false, false, false, false, false, false, false], array_map(fn (DOMElement $item): bool => $item->hasAttribute('open'), $items));
            $this->assertCount(8, $page->query("//section[@id='klausimai']//details/summary"));

            // Be FAQPage žymėjimo (Google jo nebenaudoja).
            $this->assertStringNotContainsString('FAQPage', (string) $this->get($path)->getContent());
        }
    }

    public function test_the_answers_are_the_approved_ones(): void
    {
        $this->assertSame([
            'Su ftdsk+ neribojame klientams perduodamų nuotraukų skaičiaus, dydžio ir srauto. Tai netaikoma asmeniniam archyvui, kurio niekam neperduodate, svetainių failų talpinimui ir kitų fotografų darbų perpardavimui. RAW failams yra 1 TB riba.',
            'Nemokamai gaunate 15 GB vietos ir neribotai albumų. Galerijos atsidaro adresu vardas.ftd.sk ir turi širdeles, skaidres bei atsisiuntimą su PIN kodu. Prijungti galite iki 3 įrenginių, mokėjimo kortelės nereikia.',
            'Jos iš karto nedingsta: nuotraukos ir galerijos lieka matomos, o nauji įkėlimai skaičiuojami pagal nemokamo plano limitus. Praėjus 90 dienų galime ištrinti tai, kas viršija 15 GB; prieš tai parašysime el. paštu ir leisime pasirinkti, kuriuos albumus palikti. RAW failus saugome dar 90 dienų, įspėjame likus 30 ir 7 dienoms ir tada ištriname.',
            'Ne, klientui pakanka nuorodos. El. pašto adreso galerija paprašo, kai jis pažymi pirmą širdelę. Galerijos nustatymuose galite pasirinkti, kad adreso būtų prašoma atidarant galeriją arba ir prieš atsisiuntimą.',
            'Atsisiunčiate archyvus iš dabartinės paslaugos ir įkeliate aplankus į ftdsk, o mes padedame. Jau apmokėtus ten mėnesius įskaitysime į ftdsk+, iki 12 mėnesių. ftdsk+ bus galima įsigyti nuo 2027 m. kovo.',
            'JPEG, HEIC, PNG, TIFF ir GIF iki 25 MB. Su ftdsk+ – ir RAW failus iki 200 MB kiekvieną, iš viso iki 1 TB. Vaizdo įrašų įkelti negalima.',
            'Originalai saugomi Europos Sąjungoje, bet ftdsk nepakeičia jūsų archyvo. Laikome dvi originalų kopijas – Lenkijoje ir Vokietijoje, o RAW failų – vieną. Originalus saugokite ir pas save.',
            'ftdsk neturi vaizdo įrašų, nuotraukų spaudos, parduotuvės, vandens ženklų ir galimybės prijungti savo domeną. Galerijos atsidaro adresu vardas.ftd.sk.',
        ], $this->answers('/'));

        $english = $this->answers('/en');
        $this->assertStringContainsString('number, size or traffic', $english[0]);
        $this->assertStringContainsString('up to 3 devices', $english[1]);
        $this->assertStringContainsString('warnings 30 and 7 days before', $english[2]);
        $this->assertStringContainsString('available to buy from March 2027.', $english[4]);
        $this->assertStringContainsString('RAW files up to 200 MB each, up to 1 TB in total', $english[5]);
        foreach ($english as $answer) {
            $this->assertDoesNotMatchRegularExpression('/:[a-z_]+\b/', $answer);
        }
    }

    public function test_the_numbers_come_from_the_configuration(): void
    {
        config([
            'ftdsk.device.max_per_account' => 5,
            'ftdsk.landing.credit_months' => 7,
            'ftdsk.landing.plus_end_keep_days' => 45,
            'ftdsk.raw.erase_after_days' => 60,
            'ftdsk.raw.erase_notice_days' => [20, 4],
            'ftdsk.raw.file_bytes' => 100 * 1024 * 1024,
        ]);

        $answers = $this->answers('/');
        $this->assertStringContainsString('iki 5 įrenginių', $answers[1]);
        $this->assertStringContainsString('Praėjus 45 dienų', $answers[2]);
        $this->assertStringContainsString('dar 60 dienų, įspėjame likus 20 ir 4 dienoms', $answers[2]);
        $this->assertStringContainsString('iki 7 mėnesių', $answers[4]);
        $this->assertStringContainsString('iki 100 MB kiekvieną', $answers[5]);
    }

    public function test_the_sales_month_is_not_promised_once_billing_is_on(): void
    {
        config(['ftdsk.billing.enabled' => true]);

        $this->assertStringEndsWith('iki 12 mėnesių.', $this->answers('/')[4]);
    }

    /** @return list<string> */
    private function answers(string $path): array
    {
        $answers = [];
        foreach ($this->page($path)->query("//section[@id='klausimai']//details/p") as $answer) {
            $answers[] = trim((string) preg_replace('/\s+/u', ' ', $answer->textContent));
        }

        return $answers;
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
