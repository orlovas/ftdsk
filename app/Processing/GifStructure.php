<?php

namespace App\Processing;

use RuntimeException;

/**
 * Ar GIF failas nenukirstas. libvips to nesako: animaciją, nutrūkusią po pirmo kadro, jis perskaito be klaidos ir be
 * likusių kadrų, o nuotrauka taptų „Paruošta“. Einama tik per blokų ribas, pikseliai nedekoduojami ir į atmintį
 * failas neskaitomas.
 *
 * Baigiamasis „;“ neprivalomas (kai kurie įrankiai jo nerašo): svarbu, kad failas nesibaigtų bloko viduryje.
 */
final class GifStructure
{
    private const EXTENSION = "\x21";

    private const IMAGE = "\x2C";

    /** Kadro valdymo plėtinys: po jo visada eina kadras. */
    private const FRAME_CONTROL = "\xF9";

    private const PADDING = "\x00";

    /** @param  resource  $file */
    private function __construct(private $file, private readonly int $size) {}

    public static function isTruncated(string $path): bool
    {
        $file = fopen($path, 'rb') ?: throw new RuntimeException('Cannot open '.$path);

        try {
            return ! (new self($file, (int) filesize($path)))->isWhole();
        } finally {
            fclose($file);
        }
    }

    private function isWhole(): bool
    {
        // Antraštė („GIF89a“) ir ekrano aprašas; jo 11-asis baitas sako, ar toliau eina spalvų lentelė.
        $header = $this->take(13);

        if ($header === null || ! $this->skipColors(ord($header[10]))) {
            return false;
        }

        $images = 0;
        $awaitsImage = false;

        while (($block = $this->take(1)) !== null) {
            $whole = match ($block) {
                self::EXTENSION => $this->skipExtension($awaitsImage),
                self::IMAGE => $this->skipImage(),
                self::PADDING => true,
                // „;“ – pabaiga; nežinomas baitas – ne nukirtimas, tegu sprendžia dekoderis.
                default => null,
            };

            if ($whole === null) {
                return true;
            }

            if (! $whole) {
                return false;
            }

            if ($block === self::IMAGE) {
                $images++;
                $awaitsImage = false;
            }
        }

        return $images > 0 && ! $awaitsImage;
    }

    private function skipExtension(bool &$awaitsImage): bool
    {
        // Po įvado – vienas plėtinio rūšies baitas.
        $label = $this->take(1);
        $awaitsImage = $awaitsImage || $label === self::FRAME_CONTROL;

        return $label !== null && $this->skipSubBlocks();
    }

    private function skipImage(): bool
    {
        // Vieta, matmenys ir požymiai; po spalvų lentelės – mažiausias LZW kodo dydis ir duomenys.
        $descriptor = $this->take(9);

        return $descriptor !== null && $this->skipColors(ord($descriptor[8]))
            && $this->skip(1) && $this->skipSubBlocks();
    }

    private function skipColors(int $flags): bool
    {
        return ($flags & 0x80) === 0 || $this->skip(3 * (2 << ($flags & 0x07)));
    }

    /** Blokai „ilgis + tiek baitų“, baigiami nulinio ilgio bloku. */
    private function skipSubBlocks(): bool
    {
        while (($length = $this->take(1)) !== null) {
            if ($length === "\x00") {
                return true;
            }

            if (! $this->skip(ord($length))) {
                // Kai kurie įrankiai praleidžia nulinį bloką prieš „;“ (libvips tokį failą skaito visą).
                return $length === ';' && ftell($this->file) === $this->size;
            }
        }

        return false;
    }

    /** @param  positive-int  $bytes */
    private function take(int $bytes): ?string
    {
        $data = (string) fread($this->file, $bytes);

        return strlen($data) === $bytes ? $data : null;
    }

    private function skip(int $bytes): bool
    {
        return (int) ftell($this->file) + $bytes <= $this->size && fseek($this->file, $bytes, SEEK_CUR) === 0;
    }
}
