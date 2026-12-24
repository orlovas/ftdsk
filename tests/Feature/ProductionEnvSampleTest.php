<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * .env.production.example – sąrašas, pagal kurį Sergej pildo serverio .env: pamirštas kintamasis čia reiškia teisinį puslapį be
 * įmonės kodo arba sąskaitą be PDF. Todėl kiekvienas pradinio puslapio ir mokėjimų kintamasis iš config turi būti pavyzdyje.
 */
class ProductionEnvSampleTest extends TestCase
{
    /** Turi numatytąsias reikšmes config/ftdsk.php, o pavyzdyje paminėtos žodžiais. */
    private const array WITH_DEFAULTS = ['LANDING_COMPANY_NAME', 'LANDING_CONTACT_EMAIL'];

    public function test_every_landing_and_billing_variable_is_in_the_sample(): void
    {
        preg_match_all("~env\\('((?:LANDING|BILLING|STRIPE|FTDSK_BILLING)_[A-Z_]+)'~", (string) file_get_contents(config_path('ftdsk.php')), $used);
        $this->assertContains('STRIPE_SECRET', $used[1]);

        $missing = array_diff(array_unique($used[1]), array_keys($this->sample(commented: true)), self::WITH_DEFAULTS);

        $this->assertSame([], array_values($missing));
    }

    public function test_the_sample_opens_nothing_and_holds_no_secrets(): void
    {
        $active = $this->sample();

        $this->assertSame('false', $active['LANDING_ENABLED']);
        $this->assertSame('false', $active['FTDSK_BILLING_ENABLED']);
        $this->assertSame('false', $active['STRIPE_ALLOW_LIVE_EVENTS']);
        $this->assertSame('true', $active['BILLING_INVOICE_DRAFT']);
        // Tuščia reikšmė teisinį puslapį parodytų kaip paskelbtą, tik be datos (LegalController::isDraft).
        $this->assertStringStartsWith('draft', $active['BILLING_TERMS_VERSION']);

        foreach ($this->sample(commented: true) as $name => $value) {
            if (str_starts_with($name, 'STRIPE_') && $name !== 'STRIPE_ALLOW_LIVE_EVENTS') {
                $this->assertSame('', $value, $name);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function sample(bool $commented = false): array
    {
        preg_match_all(
            $commented ? '~^(?:# )?([A-Z][A-Z_]*)=(.*)$~m' : '~^([A-Z][A-Z_]*)=(.*)$~m',
            (string) file_get_contents(base_path('.env.production.example')),
            $lines,
        );

        return array_combine($lines[1], $lines[2]);
    }
}
