<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Models\ZipPart;
use App\Storage\ZipKey;
use App\Zip\PlannedPart;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipPlanner;
use App\Zip\ZipReconciler;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 5 (5c): ZIP dalių eilutės seka albumo sudėtį.
 */
class ZipReconcileTest extends TestCase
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

    public function test_a_part_appears_only_when_the_album_has_settled_and_can_be_built(): void
    {
        $this->uploaded('a.jpg');

        $this->assertCount(0, $this->reconcile());
        $this->assertSame(0, ZipPart::query()->count());

        $this->settle();
        $building = $this->reconcile();

        $row = ZipPart::query()->sole();
        $planned = app(ZipPlanner::class)->plan($this->album)[0];
        $this->assertSame([$row->id], $building->modelKeys());
        $this->assertSame(
            [ZipPartState::Building, 1, $planned->manifestHash(), (new ZipKey($this->album, 1, $planned->manifestHash(), ZipVariant::Original))->value, $planned->bytes(), 0],
            [$row->state, $row->number, $row->manifest_hash, $row->key, $row->bytes, $row->epoch],
        );

        // Kol nesudaryta, ta pati eilutė grąžinama vėl, antros neatsiranda.
        $this->assertSame([$row->id], $this->reconcile()->modelKeys());
        $this->assertSame(1, ZipPart::query()->count());

        app(ZipPartBuilder::class)->build($row);

        $this->assertSame(ZipPartState::Ready, $row->refresh()->state);
        $this->assertCount(0, $this->reconcile());
    }

    public function test_a_waiting_part_is_not_offered_while_the_album_is_not_settled(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();
        $row = $this->reconcile()->sole();

        // Prasidėjo naujas įkėlimas: dalies sudėtis dar ta pati, bet netrukus pasikeis.
        $this->accepted('b.jpg', random_bytes(1000));

        $this->assertCount(0, $this->reconcile());
        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
    }

    public function test_a_new_photo_makes_only_the_last_part_stale_at_once_and_rebuilds_it_later(): void
    {
        config(['ftdsk.zip.max_files' => 2]);
        $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        $this->uploaded('c.jpg');
        $this->settle();
        [$first, $second] = $this->makeReady($this->reconcile());

        $fourth = $this->accepted('d.jpg', random_bytes(1000));
        $this->settle();

        // Apdorojama nuotrauka dalių nekeičia, bet albumas dar nenurimęs.
        $this->assertCount(0, $this->reconcile());
        $this->assertSame(ZipPartState::Ready, $second->refresh()->state);

        $this->processed($fourth);

        $this->assertCount(0, $this->reconcile());
        $this->assertSame([ZipPartState::Ready, ZipPartState::Stale], [$first->refresh()->state, $second->refresh()->state]);
        $this->assertSame(2, ZipPart::query()->count());

        $this->settle();
        $building = $this->reconcile();

        $this->assertSame([2], $building->pluck('number')->all());
        $this->assertSame(2, $building->sole()->files);
        $this->assertSame(3, ZipPart::query()->count());
    }

    public function test_a_composition_that_returns_reuses_the_stale_row(): void
    {
        $this->uploaded('a.jpg');
        $second = $this->uploaded('b.jpg');
        $this->settle();
        [$whole] = $this->makeReady($this->reconcile());

        // Nuotrauka dingsta iš galerijos (be pločio ji nerodoma).
        $second->forceFill(['width' => 0])->save();
        $this->settle();
        $smaller = $this->reconcile()->sole();

        $this->assertSame(ZipPartState::Stale, $whole->refresh()->state);
        $this->assertNotSame($whole->id, $smaller->id);

        $second->forceFill(['width' => 6000])->save();
        $this->settle();

        $this->assertSame([$whole->id], $this->reconcile()->modelKeys());
        // „building“ dalis, kurios sudėties nebėra, taip pat pažymima.
        $this->assertSame(ZipPartState::Stale, $smaller->refresh()->state);
        $this->assertSame(2, ZipPart::query()->count());

        app(ZipPartBuilder::class)->build($whole);
        $this->assertSame(ZipPartState::Ready, $whole->refresh()->state);
    }

    public function test_a_deleted_part_is_not_recreated_until_the_epoch_changes(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();
        $row = $this->reconcile()->sole();
        ZipPart::query()->whereKey($row->id)->update(['state' => ZipPartState::Deleted]);

        $this->assertCount(0, $this->reconcile());
        $this->assertSame(1, ZipPart::query()->count());

        $this->album->forceFill(['epoch' => 1])->save();
        $new = $this->reconcile()->sole();

        $this->assertSame([1, $row->key], [$new->epoch, $new->key]);
        $this->assertSame(ZipPartState::Deleted, $row->refresh()->state);
    }

    public function test_an_unpublished_or_trashed_album_gets_no_parts(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();

        $this->album->forceFill(['published_at' => null])->save();
        $this->assertCount(0, $this->reconcile());

        $this->album->forceFill(['published_at' => now(), 'trashed_at' => now()])->save();
        $this->assertCount(0, $this->reconcile());

        $this->assertSame(0, ZipPart::query()->count());
    }

    public function test_the_command_goes_on_after_an_album_that_fails(): void
    {
        $this->uploaded('a.jpg', 3000);
        $this->album = $this->publishedAlbum('Kita');
        $this->uploaded('b.jpg', 1000);
        $this->settle();
        // Telpa tik antrojo albumo failas: pirmajam planuotojas meta klaidą.
        config(['ftdsk.zip.max_part_bytes' => PlannedPart::END_BYTES + 80 + 2 * 5 + 1000]);

        $this->artisan('ftdsk:reconcile-zips')
            ->expectsOutput('albums: 2, building: 1, failed: 1')
            ->assertExitCode(1);

        $this->assertSame($this->album->id, ZipPart::query()->sole()->album_id);
    }

    /**
     * @return Collection<int, ZipPart>
     */
    private function reconcile(): Collection
    {
        return app(ZipReconciler::class)->reconcile($this->album);
    }

    private function settle(): void
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
    }

    /**
     * @param  Collection<int, ZipPart>  $parts
     * @return list<ZipPart>
     */
    private function makeReady(Collection $parts): array
    {
        $parts->each(fn (ZipPart $part) => app(ZipPartTransitions::class)->markReady($part));

        return array_values($parts->all());
    }
}
