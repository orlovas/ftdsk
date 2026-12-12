<?php

namespace App\Services;

/**
 * Kuo baigėsi originalo atkūrimas (OriginalRestorer), kai klaidos nebuvo.
 */
enum RestoreOutcome
{
    case Restored;
    case WouldRestore;
    case AlreadyPresent;
    case NoCopy;
    /** Šiukšlinės terminas praėjo: objektai ištrinti ar tuoj bus (TrashPurger), todėl nieko nerašyta. */
    case PastTrashTerm;
    /** Šis paleidimas įrašė objektą, bet perskaitytas jis kitoks. */
    case WrittenDiffers;
    /** Šis paleidimas įrašė objektą, bet perskaityti jo nepavyko. */
    case WrittenUnverified;
}
