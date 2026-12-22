<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Kaina eurais pagal kalbą (ICU): sveika suma – be kablelio, kitaip – du skaitmenys (lt „19,90 €“, en „€19.90“).
 * Ta pati forma pradiniame puslapyje ir pirkimo ekrane.
 */
final class Euro
{
    public static function format(int $cents, string $locale): string
    {
        return (string) Number::currency($cents / 100, 'EUR', $locale, $cents % 100 === 0 ? 0 : 2);
    }

    /** Dokumentams: centai visada („199,00 €“). */
    public static function exact(int $cents, string $locale): string
    {
        return (string) Number::currency($cents / 100, 'EUR', $locale, 2);
    }
}
