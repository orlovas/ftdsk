<?php

namespace App\Uploads;

/**
 * Ar failo pradžia atrodo kaip RAW (ar .xmp). Saugo, kad į RAW lentyną nepatektų JPEG, vaizdo įrašas ar archyvas
 * pakeistu plėtiniu. Visiems RAW plėtiniams tinka bet kuri RAW antraštė: atmesti tikrą kameros failą blogiau,
 * nei priimti pervadintą. TIFF, pervadintas į RAW, praeina.
 */
final class RawSignature
{
    /** Kiek baitų pradžioje užtenka. */
    public const HEAD_BYTES = 64;

    /** TIFF ir BigTIFF (CR2, NEF, NRW, ARW, DNG, PEF), Panasonic RW2, Olympus ORF, Fujifilm RAF. */
    private const PREFIXES = ["II*\0", "MM\0*", "II+\0", "MM\0+", "IIU\0", 'IIRO', 'IIRS', 'MMOR', 'FUJIFILMCCD-RAW'];

    public static function matches(string $extension, string $head): bool
    {
        if (in_array($extension, (array) config('ftdsk.raw.sidecar_extensions'), true)) {
            return preg_match('/^(\xEF\xBB\xBF)?\s*<(\?xpacket|\?xml|x:xmpmeta|rdf:RDF)/', $head) === 1;
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($head, $prefix)) {
                return true;
            }
        }

        // Canon CR3: ISO BMFF dėžė „ftyp“ su ženklu „crx “.
        return substr($head, 4, 8) === 'ftypcrx ';
    }
}
