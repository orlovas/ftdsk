<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Models\ZipPart;
use App\Storage\ZipKey;
use App\Zip\PlannedFile;
use App\Zip\PlannedPart;
use App\Zip\ZipPartTransitions;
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
        $planned = new PlannedPart(1, [new PlannedFile('p', 'a', 'o/test', 1000, str_repeat('a', 64), '1c291ca3', 1, 0)]);
        $parts = app(ZipPartTransitions::class);
        $parts->create($this->album->refresh(), $planned);

        $found = ZipPart::query()->sole();

        $this->assertSame(ZipPartState::Building, $found->state);
        $this->assertSame([1, 1104, 1, 1, 1, 0], [$found->number, $found->bytes, $found->files, $found->first_seq, $found->last_seq, $found->epoch]);
        $this->assertTrue($found->album->is($this->album));

        // Atšaukus prieigą (D-129) ta pati dalis statoma iš naujo kitoje epochoje.
        $this->album->forceFill(['epoch' => 1])->save();
        $parts->create($this->album, $planned);
        $this->assertThrows(fn () => $parts->create($this->album, $planned), UniqueConstraintViolationException::class);
        $this->tearDownGallery();
    }

    public function test_a_new_part_is_an_original_and_the_web_variant_may_share_its_identity(): void
    {
        $this->setUpGallery();
        $planned = new PlannedPart(1, [new PlannedFile('p', 'a', 'o/test', 1000, str_repeat('a', 64), '1c291ca3', 1, 0)]);
        $original = app(ZipPartTransitions::class)->create($this->album->refresh(), $planned);

        $this->assertSame(ZipVariant::Original, $original->variant);
        $this->assertSame(ZipVariant::Original, ZipPart::query()->findOrFail($original->id)->variant);

        // Ta pati sudėtis kaip web dydžio dalis: kita eilutė, nes unikalumas skiria rūšį (WS2, D-307).
        $web = $original->replicate();
        $web->variant = ZipVariant::Web;
        $web->key = (new ZipKey($this->album, 1, $planned->manifestHash(), ZipVariant::Web))->value;
        $web->save();

        $this->assertSame(2, ZipPart::query()->count());

        // Dubliuoti tą pačią rūšį vis tiek negalima.
        $duplicate = $web->replicate();
        $this->assertThrows(fn () => $duplicate->save(), UniqueConstraintViolationException::class);
        $this->tearDownGallery();
    }
}
