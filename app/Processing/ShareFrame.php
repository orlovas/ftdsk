<?php

namespace App\Processing;

/**
 * Kaip nuotrauka telpa į nuorodos paveikslo kadrą: tik skaičiai, be libvips. Platesnė nei aukšta – užpildo kadrą,
 * perteklinis aukštis nupjaunamas trečdaliu viršuje ir dviem trečdaliais apačioje, plotis – po lygiai. Kitaip matoma
 * visa per kadro aukštį, viduryje ant lygaus fono.
 */
final readonly class ShareFrame
{
    private function __construct(
        /** Iki kokio dydžio keičiama nuotrauka. */
        public int $width,
        public int $height,
        /** Kiek nupjaunama iš kairės ir iš viršaus. */
        public int $cropLeft,
        public int $cropTop,
        /** Kiek fono lieka kairėje. */
        public int $padLeft,
    ) {}

    public static function of(int $width, int $height, int $frameWidth, int $frameHeight): self
    {
        if ($width > $height) {
            $scale = max($frameWidth / $width, $frameHeight / $height);
            $scaledWidth = max($frameWidth, (int) round($width * $scale));
            $scaledHeight = max($frameHeight, (int) round($height * $scale));

            return new self($scaledWidth, $scaledHeight, intdiv($scaledWidth - $frameWidth, 2), intdiv($scaledHeight - $frameHeight, 3), 0);
        }

        $scaledWidth = max(1, min($frameWidth, (int) round($width * $frameHeight / $height)));

        return new self($scaledWidth, $frameHeight, 0, 0, intdiv($frameWidth - $scaledWidth, 2));
    }
}
