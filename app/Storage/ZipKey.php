<?php

namespace App\Storage;

use App\Models\Album;
use InvalidArgumentException;

/**
 * ZIP dalies objekto raktas. Vienintelis, kuriuo programa gali rašyti į originalų kibirą: jis visada prasideda
 * „z/“, o originalai guli po „o/“ (1 invariantas). Todėl writeZip() originalo perrašyti negali.
 * Raktas priklauso nuo turinio sąrašo maišos: kitas turinys – kitas raktas (5 invariantas).
 */
final readonly class ZipKey
{
    public string $value;

    public function __construct(Album $album, int $number, string $manifestHash)
    {
        if ($number < 1 || preg_match('/^[0-9a-f]{64}$/D', $manifestHash) !== 1) {
            throw new InvalidArgumentException('Not a ZIP part: '.$number.' '.$manifestHash);
        }

        $this->value = 'z/'.$album->account_id.'/'.$album->id.'/'.$number.'-'.$manifestHash.'.zip';
    }
}
