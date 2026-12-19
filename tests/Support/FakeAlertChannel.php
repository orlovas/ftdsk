<?php

namespace Tests\Support;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use PHPUnit\Framework\Assert;

/**
 * Kanalas testams: žinutės renkamos atmintyje, niekur nesiunčiamos.
 *
 * Q-091, D-259: tests/TestCase šį kanalą įdeda visiems testams, todėl kiekviena „išsiųsta“ žinutė tikrinama taisykle: nė vieno
 * el. pašto pavidalo teksto ir nė vienos asmens duomenų ar pavadinimo reikšmės, kuri tuo metu yra testo duomenų bazėje
 * (PRIVATE_COLUMNS). Ribos: nauja asmens duomenų kolonka turi būti įrašyta į PRIVATE_COLUMNS; reikšmė, kurios bazėje
 * nėra (išskyrus el. paštą), nepastebima; trumpesnės nei 4 ženklų reikšmės netikrinamos.
 */
final class FakeAlertChannel implements AlertChannel
{
    /**
     * Kurių stulpelių reikšmės į Telegram patekti negali. Lentelės ir stulpeliai, kurių (dar) nėra, praleidžiami.
     *
     * @var array<string, list<string>>
     */
    public const PRIVATE_COLUMNS = [
        'accounts' => ['email', 'slug', 'display_name', 'website_url', 'instagram', 'booking_url'],
        'albums' => ['title', 'slug'],
        'photos' => ['original_name'],
        'admins' => ['email'],
        'content_reports' => ['url', 'explanation', 'reporter_name', 'reporter_email'],
        'email_change_requests' => ['new_email'],
        'billing_profiles' => ['name', 'company_code', 'vat_code', 'address'],
    ];

    /** Trumpesnės reikšmės (pvz., „ab“) sutaptų su bet kuo ir nieko nepasakytų. */
    private const MIN_LENGTH = 4;

    /** @var list<string> */
    public array $messages = [];

    /** Kanalas neatsako (Telegram neprieinamas): send() meta AlertChannelUnavailable ir žinutė nelaikoma išsiųsta. */
    public bool $down = false;

    public function send(string $message): void
    {
        // El. pašto pavidalo tekstas – niekada, net jei tokios reikšmės duomenų bazėje nėra (įvestas, bet neišsaugotas adresas).
        Assert::assertDoesNotMatchRegularExpression('/[^\s@]+@[^\s@]+\.[^\s@]+/', $message, 'Perspėjime – el. pašto adresas (Q-091, D-259).');

        foreach (self::privateValues() as $value) {
            Assert::assertStringNotContainsStringIgnoringCase($value, $message, 'Perspėjime – asmens duomenys ar pavadinimas (Q-091, D-259).');
        }

        if ($this->down) {
            throw new AlertChannelUnavailable('The fake channel is down.');
        }

        $this->messages[] = $message;
    }

    /**
     * @return list<string>
     */
    public static function privateValues(): array
    {
        $values = [];

        try {
            DB::connection()->getPdo();
        } catch (QueryException|PDOException) {
            // Testas sąmoningai nutraukė ryšį su baze (pvz., DumpDatabaseTest: host db.example): tikrinamas tik el. pašto pavidalas.
            return [];
        }

        foreach (self::PRIVATE_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (array_filter($columns, fn (string $column): bool => Schema::hasColumn($table, $column)) as $column) {
                foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $value) {
                    if (is_string($value) && mb_strlen(trim($value)) >= self::MIN_LENGTH) {
                        $values[] = trim($value);
                    }
                }
            }
        }

        return array_values(array_unique($values));
    }
}
