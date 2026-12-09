<?php

namespace Tests\Feature;

use App\Zip\ZipOffer;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * T3: ZipOffer grąžina dabartinio plano dalis ir tik dabartinės epochos bei sudėties „ready“ dalį.
 */
class ZipOfferTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_empty_album_has_no_zip_parts(): void
    {
        $this->assertSame([], app(ZipOffer::class)->of($this->album));
    }

    public function test_offer_matches_planner_and_returns_only_ready_part_of_current_epoch_and_manifest(): void
    {
        config(['ftdsk.zip.max_files' => 2]);
        $this->uploaded('a.jpg', 1000);
        $this->uploaded('b.jpg', 1000);
        $this->uploaded('c.jpg', 1000);

        $planned = app(ZipPlanner::class)->plan($this->album);
        $this->assertCount(2, $planned);

        $transitions = app(ZipPartTransitions::class);
        $part1 = $transitions->create($this->album, $planned[0]);
        $transitions->markReady($part1);
        $transitions->create($this->album, $planned[1]);

        $offer = app(ZipOffer::class)->of($this->album);
        $this->assertCount(2, $offer);
        $this->assertSame($planned[0]->bytes(), $offer[0]['bytes']);
        $this->assertSame(count($planned[0]->files), $offer[0]['files']);
        $this->assertSame($part1->id, $offer[0]['part']?->id);
        $this->assertSame($planned[1]->bytes(), $offer[1]['bytes']);
        $this->assertNull($offer[1]['part']);

        // Kitos epochos dalis nebeatiduodama.
        $this->album->increment('epoch');
        $this->album->refresh();
        $this->assertNull(app(ZipOffer::class)->of($this->album)[0]['part']);

        // Grįžus į pradinę epochą ir pridėjus naują nuotrauką, pasikeitusios dalies „ready“ eilutė nebepatenka.
        $this->album->forceFill(['epoch' => $part1->epoch])->save();
        $this->uploaded('d.jpg', 1000);
        $updated = app(ZipOffer::class)->of($this->album);
        $this->assertSame($part1->id, $updated[0]['part']?->id);
        $this->assertNull($updated[1]['part']);
    }
}
