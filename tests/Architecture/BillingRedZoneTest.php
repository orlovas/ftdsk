<?php

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * D-487: Stripe vebhuko valdiklis ir sąskaitų išdavimas yra raudonoje zonoje (CLAUDE.md, ne daugiau 21 failas), todėl
 * Sergej juos perskaito. Jei failas pervadinamas ar išnyksta, čia sustoja, o ne tyliai iškrenta iš zonos.
 */
class BillingRedZoneTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function redFiles(): array
    {
        return [
            'webhook controller' => ['app/Http/Controllers/StripeWebhookController.php'],
            'invoice issuing' => ['app/Services/InvoiceIssuer.php'],
        ];
    }

    #[DataProvider('redFiles')]
    public function test_the_money_file_is_listed_in_the_red_zone(string $file): void
    {
        $claude = (string) file_get_contents(dirname(__DIR__, 2).'/CLAUDE.md');

        $this->assertStringContainsString('- `'.$file.'`', $claude, $file.' turi būti CLAUDE.md raudonoje zonoje (D-487).');
        $this->assertFileExists(dirname(__DIR__, 2).'/'.$file);
    }
}
