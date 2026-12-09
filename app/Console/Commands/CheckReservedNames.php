<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Support\SlugPolicy;
use Illuminate\Console\Command;

/**
 * Esami fotografų adresai, kurie pagal dabartinę SlugPolicy būtų uždrausti (D-324, sprendimas 5): tik skaito ir spausdina.
 * Šie adresai lieka ir galerijos pas juos veikia; komanda parodo, kur kolizija su nauju sąrašu ar forma galima.
 */
class CheckReservedNames extends Command
{
    protected $signature = 'ftdsk:check-reserved';

    protected $description = 'Parodo esamus adresus, kurie dabar būtų uždrausti (rezervuotas vardas, šablonas ar forma); nieko nekeičia';

    private const REASONS = [
        SlugPolicy::NAME => 'vardas iš sąrašo (names.reserved)',
        SlugPolicy::PATTERN => 'šablonas (names.reserved_patterns)',
        SlugPolicy::FORMAT => 'forma',
        SlugPolicy::LENGTH => 'ilgis',
    ];

    public function handle(): int
    {
        $found = 0;

        Account::query()->whereNotNull('slug')->orderBy('slug')->each(function (Account $account) use (&$found): void {
            $violation = SlugPolicy::violation((string) $account->slug);

            if ($violation !== null) {
                $found++;
                $this->line($account->slug.': '.self::REASONS[$violation]);
            }
        });

        $this->line($found === 0 ? 'Visi esami adresai tinka.' : 'Uždraustų esamų adresų: '.$found.' (jie lieka, nieko nekeista).');

        return self::SUCCESS;
    }
}
