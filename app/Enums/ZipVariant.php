<?php

namespace App\Enums;

/**
 * Kokį failą ZIP dalis neša: originalą ar web dydžio .jpg (WS2). Nuo to priklauso objekto raktas ir archyvo vardai.
 */
enum ZipVariant: string
{
    case Original = 'original';
    case Web = 'web';
}
