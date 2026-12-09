<?php

namespace App\Admin;

use App\Models\Account;
use Illuminate\Support\Carbon;

/**
 * Paskyros sąlygų forma administravime (LIM3, D-326): kaip sutartos ribos rodomos ir kaip skaitomos atgal.
 *
 * Apimtis – GB (iki 2 skaitmenų po kablelio), failo dydis – MB, abu 1024 pagrindu, kaip tarifų skaičiai. Forma ir
 * stulpelis lyginami forma pavidalu (units()): jei laukas nepaliestas, stulpelis nekeičiamas, net jei reikšmė į jį pateko
 * ne iš formos ir nesidalija į GB ar MB lygiai.
 */
final class AccountTerms
{
    public const BYTES_PER_GB = 1024 ** 3;

    public const BYTES_PER_MB = 1024 ** 2;

    /**
     * Ribos reikšmė forma pavidalu: be nereikšmingų nulių, tuščia – nėra sutarties (galioja tarifas).
     */
    public static function units(?int $bytes, int $unit): string
    {
        if ($bytes === null) {
            return '';
        }

        return rtrim(rtrim(number_format($bytes / $unit, 2, '.', ''), '0'), '.');
    }

    /**
     * Forma pavidalo reikšmė baitais; tuščia – null. Kviečiama po validacijos (skaičius, ne daugiau kaip 2 skaitmenys po kablelio).
     */
    public static function bytes(?string $input, int $unit): ?int
    {
        if ($input === null || trim($input) === '') {
            return null;
        }

        return (int) round((float) $input * $unit);
    }

    /**
     * Tarifo pabaiga forma pavidalu (UTC data), tuščia – be pabaigos.
     */
    public static function date(Account $account): string
    {
        return $account->plan_until?->copy()->utc()->format('Y-m-d') ?? '';
    }

    /**
     * Pabaiga, kaip ją saugo pakvietimai: nurodytos UTC datos paskutinė sekundė (D-328).
     */
    public static function endOfDay(string $date): Carbon
    {
        return Carbon::parse($date, 'UTC')->endOfDay();
    }
}
