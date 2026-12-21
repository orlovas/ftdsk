<?php

namespace App\Enums;

/** Kodėl ruošiamas visų albumų eksportas (account_exports.reason, D-452). Reikšmės saugomos bazėje, todėl nekeičiamos. */
enum ExportReason: string
{
    // Fotografas paprašė pats: ne dažniau kaip kartą per ftdsk.export.regular_every_days.
    case Regular = 'regular';

    // Paslauga uždaroma (ToS 8 skyrius). Pradeda operatorius, be ribos.
    case Closure = 'closure';

    // Sutartis nutraukiama (ToS 4.4, 7.7). Pradeda operatorius, be ribos.
    case Termination = 'termination';

    /**
     * Ką gali pradėti operatorius.
     *
     * @return list<self>
     */
    public static function byOperator(): array
    {
        return [self::Closure, self::Termination];
    }
}
