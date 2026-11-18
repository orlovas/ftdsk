<?php

namespace App\Processing;

/**
 * Failo tipo atpažinimas pagal pirmuosius baitus (D-029, 1 žingsnis): JPEG, HEIC, PNG, TIFF.
 * Plėtinys nežiūrimas: fotografas gali turėti .jpg su PNG viduje, bet ne tekstą ar vaizdo įrašą.
 */
final class Signature
{
    /** Kiek pradžios baitų pakanka visiems tipams, įskaitant HEIC „ftyp“ markerių sąrašą. */
    public const HEAD_BYTES = 128;

    private const HEIC_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis'];

    private const GENERIC_BRANDS = ['mif1', 'msf1'];

    /**
     * @return 'jpeg'|'png'|'tiff'|'heic'|null null – ne vienas iš leidžiamų tipų
     */
    public static function detect(string $head): ?string
    {
        return match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($head, "II*\x00"), str_starts_with($head, "MM\x00*"),
            str_starts_with($head, "II+\x00"), str_starts_with($head, "MM\x00+") => 'tiff',
            self::isHeic($head) => 'heic',
            default => null,
        };
    }

    /**
     * HEIC yra ISO BMFF failas: pirmoji dėžė „ftyp“, pagrindinis ar suderinamas ženklas iš HEVC šeimos.
     * AVIF (pagrindinis „avif“) čia nepriimamas: jo įkelti neleidžiama.
     */
    private static function isHeic(string $head): bool
    {
        if (strlen($head) < 16 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }

        $size = unpack('N', substr($head, 0, 4));
        $end = min(strlen($head), max(16, (int) ($size[1] ?? 0)));
        $major = substr($head, 8, 4);

        if (in_array($major, self::HEIC_BRANDS, true)) {
            return true;
        }

        if (! in_array($major, self::GENERIC_BRANDS, true)) {
            return false;
        }

        for ($offset = 16; $offset + 4 <= $end; $offset += 4) {
            if (in_array(substr($head, $offset, 4), self::HEIC_BRANDS, true)) {
                return true;
            }
        }

        return false;
    }
}
