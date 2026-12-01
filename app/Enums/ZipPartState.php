<?php

namespace App\Enums;

/**
 * ZIP dalies būsena (B-02, 0.3).
 */
enum ZipPartState: string
{
    case Building = 'building';
    case Ready = 'ready';
    // Albumo sudėtis pasikeitė: dalis svečiui nebeduodama, statoma nauja.
    case Stale = 'stale';
    // Prieiga atšaukta (D-129). Objektas saugykloje lieka.
    case Deleted = 'deleted';
}
