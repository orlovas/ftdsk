<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * .env.production.example – sąrašas, pagal kurį Sergej pildo serverio .env: pamirštas kintamasis čia reiškia teisinį puslapį be
 * įmonės kodo arba sąskaitą be PDF. Todėl kiekvienas pradinio puslapio ir mokėjimų kintamasis iš config turi būti pavyzdyje.
 */
class ProductionEnvSampleTest extends TestCase
{
    public function test_every_landing_and_billing_variable_is_in_the_sample(): void
    {
        preg_match_all("~env\\('((?:LANDING|BILLING|STRIPE|FTDSK_BILLING)_[A-Z_]+)'~", (string) file_get_contents(config_path('ftdsk.php')), $used);
        $this->assertContains('STRIPE_SECRET', $used[1]);

        $this->assertSame([], array_values(array_diff(array_unique($used[1]), array_column($this->lines(), 'name'))));
    }

    public function test_what_the_first_release_needs_is_not_commented_out(): void
    {
        // Be jų teisiniai puslapiai rodomi be įmonės kodo ir adreso.
        $this->assertSame('', $this->active('LANDING_COMPANY_CODE'));
        $this->assertSame('', $this->active('LANDING_COMPANY_ADDRESS'));
        // Tuščia reikšmė puslapį parodytų kaip paskelbtą, tik be datos (LegalController::isDraft).
        $this->assertStringStartsWith('draft', $this->active('BILLING_TERMS_VERSION'));
    }

    public function test_the_sample_opens_no_payments_and_holds_no_stripe_keys(): void
    {
        $this->assertSame('false', $this->active('LANDING_ENABLED'));
        $this->assertSame('false', $this->active('FTDSK_BILLING_ENABLED'));
        $this->assertSame('false', $this->active('STRIPE_ALLOW_LIVE_EVENTS'));
        $this->assertSame('true', $this->active('BILLING_INVOICE_DRAFT'));

        foreach ($this->lines() as $line) {
            if (str_starts_with($line['name'], 'STRIPE_') && $line['name'] !== 'STRIPE_ALLOW_LIVE_EVENTS') {
                $this->assertSame('', $line['value'], $line['name']);
            }
        }
    }

    /** Vienintelė veikianti (neužkomentuota) kintamojo eilutė. */
    private function active(string $name): string
    {
        $lines = array_filter($this->lines(), fn (array $line): bool => $line['name'] === $name && $line['active']);
        $this->assertCount(1, $lines, $name);

        return array_values($lines)[0]['value'];
    }

    /**
     * @return list<array{name: string, value: string, active: bool}>
     */
    private function lines(): array
    {
        preg_match_all('~^(# ?)?([A-Z][A-Z_]*)=(.*)$~m', (string) file_get_contents(base_path('.env.production.example')), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match): array => ['name' => $match[2], 'value' => $match[3], 'active' => $match[1] === ''], $matches);
    }
}
