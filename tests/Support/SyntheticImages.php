<?php

namespace Tests\Support;

use Jcupitt\Vips\BandFormat;
use Jcupitt\Vips\ForeignKeep;
use Jcupitt\Vips\Image;

/**
 * Sugeneruoti bandomieji vaizdai. Tikrų nuotraukų saugykloje ir testuose nėra (CLAUDE.md).
 *
 * Pagrindas – keturi spalvoti ketvirčiai (kairėje viršuje raudonas, dešinėje viršuje žalias,
 * kairėje apačioje mėlynas, dešinėje apačioje geltonas): pagal juos matyti, ar vaizdas pasuktas teisingai.
 */
final class SyntheticImages
{
    public const RED = [220, 30, 30];

    public const GREEN = [30, 200, 30];

    public const BLUE = [30, 30, 220];

    public const YELLOW = [230, 230, 30];

    /** Sugalvotos koordinatės (Vilniaus centras), kad būtų ką ieškoti EXIF dalyje. */
    public const GPS_NEEDLE = 'GPS';

    /**
     * GIF89a be libvips: kiekvienas kadras – viena spalva iš keturių, paeiliui.
     */
    public static function gif(int $width, int $height, int $frames): string
    {
        $gif = 'GIF89a'.pack('vv', $width, $height)."\x91\x00\x00"
            .pack('C12', ...self::RED, ...self::GREEN, ...self::BLUE, ...self::YELLOW)
            ."!\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";

        for ($frame = 0; $frame < $frames; $frame++) {
            // LZW be suspaudimo: kas du taškus „clear“, todėl kodai visada 3 bitų.
            $codes = [4];

            for ($pixel = 1; $pixel <= $width * $height; $pixel++) {
                $codes[] = $frame % 4;

                if ($pixel % 2 === 0) {
                    $codes[] = 4;
                }
            }

            $codes[] = 5;
            $data = '';
            $bits = 0;
            $count = 0;

            foreach ($codes as $code) {
                $bits |= $code << $count;

                for ($count += 3; $count >= 8; $count -= 8) {
                    $data .= chr($bits & 255);
                    $bits >>= 8;
                }
            }

            $data .= $count > 0 ? chr($bits & 255) : '';
            $gif .= "!\xF9\x04\x00\x0A\x00\x00\x00,".pack('vvvv', 0, 0, $width, $height)."\x00\x02";

            foreach (str_split($data, 255) as $block) {
                $gif .= chr(strlen($block)).$block;
            }

            $gif .= "\x00";
        }

        return $gif.';';
    }

    /**
     * Vaizdas tokiu, kokį jį turi matyti žiūrovas.
     *
     * @param  int  $width  lyginis
     * @param  int  $height  lyginis
     */
    public static function upright(int $width, int $height): Image
    {
        $quarter = fn (array $rgb): Image => Image::black((int) ($width / 2), (int) ($height / 2), ['bands' => 3])
            ->add($rgb)
            ->cast(BandFormat::UCHAR);

        $top = $quarter(self::RED)->join($quarter(self::GREEN), 'horizontal');
        $bottom = $quarter(self::BLUE)->join($quarter(self::YELLOW), 'horizontal');

        return $top->join($bottom, 'vertical')->copy(['interpretation' => 'srgb']);
    }

    /**
     * Failas, kurį fotoaparatas parašytų su EXIF orientacija: saugomi pikseliai pasukti,
     * o žymė liepia žiūrovui juos pasukti atgal. Palaikomos orientacijos 1, 3, 6 ir 8.
     */
    public static function jpegWithOrientation(int $uprightWidth, int $uprightHeight, int $orientation, bool $gps = true): string
    {
        $stored = match ($orientation) {
            1 => self::upright($uprightWidth, $uprightHeight),
            3 => self::upright($uprightWidth, $uprightHeight)->rot180(),
            6 => self::upright($uprightWidth, $uprightHeight)->rot270(),
            8 => self::upright($uprightWidth, $uprightHeight)->rot90(),
        };

        return self::withExif(self::jpeg($stored), $orientation, $gps);
    }

    /**
     * „Nuotrauka“ apkrovimo bandymams: sklandūs spalvų perėjimai su triukšmu, kad JPEG svertų kaip tikras kadras.
     * Skirtingi seed duoda skirtingus failus.
     */
    public static function photo(int $width, int $height, int $seed, float $noise = 12.0): Image
    {
        $channel = fn (int $band): Image => Image::xyz($width, $height)->extract_band(0)
            ->multiply(255 / max(1, $width))
            ->add(Image::xyz($width, $height)->extract_band(1)->multiply(60 / max(1, $height)))
            ->add($band * 40 + $seed * 7)
            ->add(Image::gaussnoise($width, $height, ['sigma' => $noise, 'mean' => 0, 'seed' => $seed * 10 + $band]));

        return $channel(0)->bandjoin([$channel(1), $channel(2)])->cast(BandFormat::UCHAR)->copy(['interpretation' => 'srgb']);
    }

    public static function jpeg(Image $image, int $quality = 90, ?string $profileFile = null): string
    {
        $options = ['Q' => $quality, 'keep' => ForeignKeep::NONE];

        if ($profileFile !== null) {
            $options['keep'] = ForeignKeep::ICC;
            $options['profile'] = $profileFile;
        }

        return $image->writeToBuffer('.jpg', $options);
    }

    public static function png(Image $image): string
    {
        return $image->writeToBuffer('.png');
    }

    /**
     * 16 bitų TIFF: toks eina iš Lightroom, kai fotografas eksportuoja „TIFF 16 bit“.
     */
    public static function tiff16(Image $image): string
    {
        // multiply grąžina slankųjį kablelį, todėl į ushort verčiama po dauginimo.
        return $image->multiply(257)->cast(BandFormat::USHORT)->copy(['interpretation' => 'rgb16'])->writeToBuffer('.tif');
    }

    public static function heic(Image $image): string
    {
        return $image->writeToBuffer('.heic', ['Q' => 70, 'compression' => 'hevc']);
    }

    /**
     * JPEG, nukirptas per pusę: parašas teisingas, bet dekoduoti iki galo neįmanoma.
     */
    public static function truncated(string $jpeg): string
    {
        return substr($jpeg, 0, (int) (strlen($jpeg) / 2));
    }

    /**
     * Vaizdas su įdėtu Adobe RGB profiliu; pikseliai – viena vientisa spalva.
     * Failo kelias grąžinamas tam, kad testas jį ištrintų.
     *
     * @param  list<int>  $rgb  Adobe RGB reikšmės
     */
    public static function adobeRgbJpeg(array $rgb, int $size = 400): string
    {
        $profile = tempnam(sys_get_temp_dir(), 'adobe-');
        file_put_contents($profile, self::adobeRgbProfile());

        try {
            $patch = Image::black($size, $size, ['bands' => 3])->add($rgb)->cast(BandFormat::UCHAR)->copy(['interpretation' => 'srgb']);

            return self::jpeg($patch, 95, $profile);
        } finally {
            if (is_file($profile)) {
                unlink($profile);
            }
        }
    }

    /**
     * Ką sRGB turi rodyti Adobe RGB (1998) spalva: skaičiuojama formulėmis, ne libvips (testo etalonas).
     *
     * @param  list<int>  $rgb
     * @return list<int>
     */
    public static function adobeToSrgb(array $rgb): array
    {
        $linear = array_map(fn (int $v): float => ($v / 255) ** 2.19921875, $rgb);

        // Adobe RGB (D50) → XYZ (D50).
        $x = 0.60974 * $linear[0] + 0.20528 * $linear[1] + 0.14919 * $linear[2];
        $y = 0.31111 * $linear[0] + 0.62567 * $linear[1] + 0.06322 * $linear[2];
        $z = 0.01947 * $linear[0] + 0.06087 * $linear[1] + 0.74457 * $linear[2];

        // XYZ (D50) → tiesinis sRGB (Bradford pritaikytas D50).
        $out = [
            3.1338561 * $x - 1.6168667 * $y - 0.4906146 * $z,
            -0.9787684 * $x + 1.9161415 * $y + 0.0334540 * $z,
            0.0719453 * $x - 0.2289914 * $y + 1.4052427 * $z,
        ];

        return array_map(function (float $c): int {
            $c = max(0.0, min(1.0, $c));
            $encoded = $c <= 0.0031308 ? 12.92 * $c : 1.055 * ($c ** (1 / 2.4)) - 0.055;

            return (int) round($encoded * 255);
        }, $out);
    }

    /**
     * Adobe RGB (1998) ICC profilis (matricinis, gama 2,19921875), surinktas iš baitų.
     */
    public static function adobeRgbProfile(): string
    {
        $fixed = fn (float $v): string => pack('N', (int) round($v * 65536) & 0xFFFFFFFF);
        $xyz = fn (float $x, float $y, float $z): string => 'XYZ '."\0\0\0\0".$fixed($x).$fixed($y).$fixed($z);
        $curve = 'curv'."\0\0\0\0".pack('N', 1).pack('n', 563)."\0\0";
        $text = fn (string $s): string => 'text'."\0\0\0\0".$s."\0";
        $description = 'desc'."\0\0\0\0".pack('N', 14).'Adobe RGB test'."\0".str_repeat("\0", 4 + 4 + 2 + 1 + 67);

        $tags = [
            'cprt' => $text('Generated for tests'),
            'desc' => $description,
            'wtpt' => $xyz(0.96429, 1.0, 0.82510),
            'rXYZ' => $xyz(0.60974, 0.31111, 0.01947),
            'gXYZ' => $xyz(0.20528, 0.62567, 0.06087),
            'bXYZ' => $xyz(0.14919, 0.06322, 0.74457),
            'rTRC' => $curve,
            'gTRC' => $curve,
            'bTRC' => $curve,
        ];

        $table = pack('N', count($tags));
        $body = '';
        $offset = 128 + 4 + 12 * count($tags);

        foreach ($tags as $signature => $data) {
            $padded = $data.str_repeat("\0", (4 - strlen($data) % 4) % 4);
            $table .= $signature.pack('N', $offset).pack('N', strlen($data));
            $body .= $padded;
            $offset += strlen($padded);
        }

        $header = pack('N', $offset)."\0\0\0\0".pack('N', 0x02200000).'mntr'.'RGB '.'XYZ '
            .str_repeat("\0", 12).'acsp'.str_repeat("\0", 4 + 4 + 4 + 4 + 8 + 4)
            .$fixed(0.9642).$fixed(1.0).$fixed(0.8249)
            .str_repeat("\0", 4 + 16 + 28);

        return $header.$table.$body;
    }

    /**
     * Įterpia EXIF (APP1) iškart po SOI: orientacija ir, jei prašoma, GPS koordinatės.
     */
    public static function withExif(string $jpeg, int $orientation, bool $gps): string
    {
        $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).$value;

        $ifd0 = [$entry(0x0112, 3, 1, pack('v', $orientation)."\0\0")];

        if ($gps) {
            $ifd0[] = $entry(0x8825, 4, 1, pack('V', 8 + 2 + 12 * 2 + 4));
        }

        $tiff = 'II'.pack('v', 42).pack('V', 8).pack('v', count($ifd0)).implode('', $ifd0).pack('V', 0);

        if ($gps) {
            $gpsIfdSize = 2 + 12 * 4 + 4;
            $dataOffset = strlen($tiff) + $gpsIfdSize;
            $rational = fn (int ...$n): string => implode('', array_map(fn (int $v): string => pack('VV', $v, 1), $n));

            $tiff .= pack('v', 4)
                .$entry(1, 2, 2, "N\0\0\0")
                .$entry(2, 5, 3, pack('V', $dataOffset))
                .$entry(3, 2, 2, "E\0\0\0")
                .$entry(4, 5, 3, pack('V', $dataOffset + 24))
                .pack('V', 0)
                .$rational(54, 41, 18)
                .$rational(25, 16, 45);
        }

        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\0\0".$tiff;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }
}
