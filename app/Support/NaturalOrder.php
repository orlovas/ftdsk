<?php

namespace App\Support;

use Collator;

/**
 * Vardų tvarka, kokios tikisi žmogus: lietuviška abėcėlė („Šventė“ prieš „Vakarą“), skaičiai – pagal reikšmę
 * („IMG_2“ prieš „IMG_10“). Viena skyriams (Sections) ir nuotraukoms (PhotoOrder).
 */
final class NaturalOrder
{
    private static ?Collator $collator = null;

    public static function compare(string $a, string $b): int
    {
        if (self::$collator === null) {
            self::$collator = new Collator('lt_LT');
            self::$collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        }

        return (int) self::$collator->compare($a, $b);
    }
}
