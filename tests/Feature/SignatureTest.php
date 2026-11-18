<?php

namespace Tests\Feature;

use App\Processing\Signature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Failo tipas pagal pirmuosius baitus (D-029, 1 žingsnis).
 */
class SignatureTest extends TestCase
{
    /**
     * @return array<string, array{string, string|null}>
     */
    public static function heads(): array
    {
        $ftyp = fn (string $major, string ...$compatible): string => pack('N', 16 + 4 * count($compatible)).'ftyp'.$major."\0\0\0\0".implode('', $compatible);

        return [
            'jpeg' => ["\xFF\xD8\xFF\xE0\x00\x10JFIF", 'jpeg'],
            'jpeg with exif first' => ["\xFF\xD8\xFF\xE1\x00\x10Exif", 'jpeg'],
            'png' => ["\x89PNG\r\n\x1A\n\x00\x00\x00\x0DIHDR", 'png'],
            'tiff little endian' => ["II*\x00\x08\x00\x00\x00", 'tiff'],
            'tiff big endian' => ["MM\x00*\x00\x00\x00\x08", 'tiff'],
            'bigtiff' => ["II+\x00\x08\x00\x00\x00", 'tiff'],
            'heic' => [$ftyp('heic', 'mif1', 'heic'), 'heic'],
            'heic from iphone (mif1 first)' => [$ftyp('mif1', 'MiHE', 'heic', 'mif1'), 'heic'],
            'heix' => [$ftyp('heix'), 'heic'],
            'avif is not accepted' => [$ftyp('avif', 'mif1', 'miaf'), null],
            'mp4 is not accepted' => [$ftyp('isom', 'iso2', 'mp41'), null],
            'mov is not accepted' => [$ftyp('qt  '), null],
            'text' => ['Sveiki, tai ne nuotrauka.', null],
            'gif' => ['GIF89a'."\x01\x00\x01\x00", null],
            'pdf' => ['%PDF-1.7', null],
            'empty' => ['', null],
            'too short' => ["\xFF\xD8", null],
        ];
    }

    #[DataProvider('heads')]
    public function test_the_type_is_recognised_from_the_first_bytes(string $head, ?string $expected): void
    {
        $this->assertSame($expected, Signature::detect($head));
    }
}
