<?php

namespace Tests\Feature;

use App\Http\Controllers\LegalController;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Teisinių puslapių maršrutai (24-LEGAL-PROD.md): kol `legal.*` tekstų nėra, /salygos rodo beta sąlygas, kiti – 404;
 * kintamieji ateina tik iš nustatymų, redakcija – ta pati, kurią priima pirkėjas (D-498).
 */
class LegalRoutesTest extends TestCase
{
    public function test_the_addresses_are_the_ones_the_texts_link_to(): void
    {
        $this->assertSame('/salygos', parse_url(route('legal.terms'), PHP_URL_PATH));
        $this->assertSame('/salygos/duomenu-tvarkymas', parse_url(route('legal.dpa'), PHP_URL_PATH));
        $this->assertSame('/privatumas', parse_url(route('legal.privacy'), PHP_URL_PATH));
        $this->assertSame('/subtvarkytojai', parse_url(route('legal.subprocessors'), PHP_URL_PATH));
    }

    public function test_the_pages_open_when_their_texts_exist_and_until_then_the_terms_are_the_beta_terms(): void
    {
        // Abi būsenos tikrinamos visada: be tekstų (dabar) ir su jais (po PR legal-pages). Šalinti kartu su beta sąlygomis.
        if (! Lang::has('legal.tos')) {
            $this->get('/salygos')->assertOk()->assertSeeText(__('ftdsk.beta_terms.title'));
        }

        foreach (['dpa' => '/salygos/duomenu-tvarkymas', 'privacy' => '/privatumas', 'subprocessors' => '/subtvarkytojai'] as $key => $path) {
            Lang::has('legal.'.$key) ? $this->get($path)->assertOk() : $this->get($path)->assertNotFound();
        }
    }

    public function test_the_page_language_follows_the_visitor(): void
    {
        $this->withHeader('Accept-Language', 'en')->get('/salygos')->assertOk()->assertSee('<html lang="en"', false);
        $this->withHeader('Accept-Language', 'lt')->get('/salygos')->assertOk()->assertSee('<html lang="lt"', false);
    }

    public function test_the_replacements_come_from_the_settings_and_the_version_is_the_purchase_version(): void
    {
        config([
            'ftdsk.landing.company_name' => 'MB Jodian',
            'ftdsk.landing.company_code' => '123456789',
            'ftdsk.landing.company_address' => 'Vilnius',
            'ftdsk.billing.terms_version' => '2027-02-01',
        ]);

        $this->assertSame(
            ['company' => 'MB Jodian', 'code' => '123456789', 'address' => 'Vilnius', 'date' => '2027-02-01'],
            LegalController::replacements(),
        );
        $this->assertFalse(LegalController::isDraft());

        config(['ftdsk.billing.terms_version' => 'draft-2026-12', 'ftdsk.landing.company_name' => '']);

        $this->assertTrue(LegalController::isDraft());
        $this->assertSame('MB Jodian', LegalController::replacements()['company']);
    }
}
