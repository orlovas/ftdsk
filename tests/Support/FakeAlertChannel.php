<?php

namespace Tests\Support;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;

/**
 * Kanalas testams: žinutės renkamos atmintyje, niekur nesiunčiamos.
 *
 * Q-091, D-259: kiekviena žinutė, kurią bet kuris testas „išsiunčia“, tikrinama taisykle, o ne sąrašu – joje negali būti
 * nė vienos asmens duomenų ar pavadinimo reikšmės, kuri tuo metu yra testo duomenų bazėje (PRIVATE_COLUMNS). Naujas
 * perspėjimas su el. paštu, vardu ar albumo pavadinimu krenta bet kuriame teste, kuris jį sukelia.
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
    ];

    /** Trumpesnės reikšmės (pvz., „ab“) sutaptų su bet kuo ir nieko nepasakytų. */
    private const MIN_LENGTH = 4;

    /** @var list<string> */
    public array $messages = [];

    /** Kanalas neatsako (Telegram neprieinamas): send() meta AlertChannelUnavailable ir žinutė nelaikoma išsiųsta. */
    public bool $down = false;

    public function send(string $message): void
    {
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
