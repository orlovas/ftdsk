<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Storage\ZipKey;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * B-02, PR 5 (5b-1): programa gali rašyti tik į „z/“ (1 invariantas).
 */
class ZipKeyTest extends TestCase
{
    public function test_a_zip_key_can_only_point_into_the_zip_folder(): void
    {
        $album = new Album;
        $album->id = 'albumas';
        $album->account_id = 'paskyra';
        $hash = str_repeat('a', 64);

        $this->assertSame('z/paskyra/albumas/2-'.$hash.'.zip', (new ZipKey($album, 2, $hash))->value);

        foreach ([[1, '../../o/x'], [1, $hash."\n"], [1, str_repeat('A', 64)], [0, $hash]] as [$number, $manifest]) {
            $this->assertThrows(fn () => new ZipKey($album, $number, $manifest), InvalidArgumentException::class);
        }
    }
}
