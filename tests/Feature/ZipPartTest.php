<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Models\ZipPart;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 5 (5a-1): ZIP dalies eilutė.
 */
class ZipPartTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    public function test_a_part_is_stored_once_per_manifest_and_epoch(): void
    {
        $this->setUpGallery();
        $this->part(epoch: 0)->save();

        $found = ZipPart::query()->sole();

        $this->assertSame(ZipPartState::Building, $found->state);
        $this->assertSame([1, 1102, 1, 1, 1, 0], [$found->number, $found->bytes, $found->files, $found->first_seq, $found->last_seq, $found->epoch]);
        $this->assertTrue($found->album->is($this->album));

        // Atšaukus prieigą (D-129) ta pati dalis statoma iš naujo kitoje epochoje.
        $this->part(epoch: 1)->save();
        $this->assertThrows(fn () => $this->part(epoch: 1)->save(), UniqueConstraintViolationException::class);
        $this->tearDownGallery();
    }

    private function part(int $epoch): ZipPart
    {
        $part = new ZipPart;
        $part->album_id = $this->album->id;
        $part->number = 1;
        $part->manifest_hash = str_repeat('a', 64);
        $part->key = 'z/test';
        $part->bytes = 1102;
        $part->files = 1;
        $part->first_seq = 1;
        $part->last_seq = 1;
        $part->epoch = $epoch;
        $part->state = ZipPartState::Building;

        return $part;
    }
}
