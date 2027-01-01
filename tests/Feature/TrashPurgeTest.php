<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Services\AlbumTrash;
use App\Services\RawTransitions;
use App\Storage\ArchiveStore;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F3 (D-358, D-364, D-365): po termino objektai dingsta iš visų saugyklų, o iki jo – nieko netrinama.
 */
class TrashPurgeTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeArchiveStore $archive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
        config(['ftdsk.archive.host' => 'archive.test', 'ftdsk.trash.purge_enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_a_deleted_photo_is_erased_from_every_store_only_after_the_term(): void
    {
        [$deleted, $kept] = [$this->copied('a.jpg'), $this->copied('b.jpg')];
        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($this->album);
        $zip = ZipPart::query()->firstOrFail()->key;
        $this->originals->putContents($zip, 'zip with both photos');
        $keys = $deleted->previews->pluck('key')->all();
        // Failas be eilutės: apdorojimas jį įrašė, o eilutės nebespėjo (nuotrauka jau buvo ištrinta).
        $orphan = Photo::previewFolder($deleted->album_id, $deleted->id).'web-orphan.jpg';
        file_put_contents($this->root.'/'.$orphan, 'orphan');
        $keys[] = $orphan;
        $this->transitions->delete($this->album, [$deleted->id]);

        $this->travel((int) config('ftdsk.trash.days'))->days();
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 0')->assertSuccessful();
        $this->assertArrayHasKey($deleted->original_key, $this->originals->objects);

        $this->travel(2)->hours();
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 1')->assertSuccessful();

        $this->assertNotNull($deleted->refresh()->purged_at);
        $this->assertArrayNotHasKey($deleted->original_key, $this->originals->objects);
        $this->assertArrayNotHasKey($deleted->original_key, $this->archive->contents);
        $this->assertArrayNotHasKey($zip, $this->originals->objects);
        $this->assertSame('stale', ZipPart::query()->firstOrFail()->state->value);
        foreach ($keys as $key) {
            $this->assertFileDoesNotExist($this->root.'/'.$key);
        }
        $this->assertNull($kept->refresh()->purged_at);
        $this->assertArrayHasKey($kept->original_key, $this->originals->objects);
        $this->assertArrayHasKey($kept->original_key, $this->archive->contents);
        $this->assertFileExists($this->root.'/'.$kept->previews->firstOrFail()->key);
    }

    public function test_erasing_a_file_that_was_never_in_a_zip_leaves_the_parts_alone(): void
    {
        $this->copied('a.jpg');
        $broken = $this->accepted('b.jpg');
        $this->transitions->reject($broken, 'signature');
        $this->copied('c.jpg');
        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($this->album);
        $zip = ZipPart::query()->firstOrFail();
        $this->originals->putContents($zip->key, 'zip with a and c');
        $state = $zip->state;
        $this->transitions->delete($this->album, [$broken->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 1')->assertSuccessful();

        $this->assertArrayNotHasKey($broken->original_key, $this->originals->objects);
        $this->assertArrayHasKey($zip->key, $this->originals->objects);
        $this->assertSame($state, $zip->refresh()->state);
    }

    public function test_a_trashed_gallery_is_erased_after_the_term_and_cannot_be_restored(): void
    {
        $photo = $this->copied('a.jpg');
        app(AlbumTrash::class)->trash($this->album);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('galleries: 1')->assertSuccessful();

        $this->assertNotNull($this->album->refresh()->purged_at);
        $this->assertArrayNotHasKey($photo->original_key, $this->originals->objects);
        $this->assertFalse(app(AlbumTrash::class)->restore($this->album));
    }

    public function test_nothing_is_erased_while_the_switch_is_off_or_the_gallery_is_blocked(): void
    {
        $photo = $this->copied('a.jpg');
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        config(['ftdsk.trash.purge_enabled' => false]);
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('nothing erased')->assertSuccessful();
        $this->artisan('ftdsk:purge-trash --dry-run')->expectsOutputToContain('photos: 1')->assertSuccessful();
        config(['ftdsk.trash.purge_enabled' => true]);
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 0')->assertSuccessful();

        $this->assertNull($photo->refresh()->purged_at);
        $this->assertArrayHasKey($photo->original_key, $this->originals->objects);
    }

    public function test_a_failing_second_store_keeps_the_photo_for_the_next_run(): void
    {
        $photo = $this->copied('a.jpg');
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();
        $this->archive->down = true;

        $this->artisan('ftdsk:purge-trash')->assertFailed();
        $this->assertNull($photo->refresh()->purged_at);

        $this->archive->down = false;
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 1')->assertSuccessful();
        $this->assertNotNull($photo->refresh()->purged_at);
    }

    public function test_photos_that_keep_failing_do_not_hold_back_raw_files(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $raws = $this->app->make(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'a.cr3', 1000, now()->addHour());
        $this->originals->put($raw->original_key, 1000);
        $raws->confirmUpload($raw);
        $raws->delete($this->album, [$raw->id]);
        $photos = array_map(fn (int $i) => $this->copied('p'.$i.'.jpg')->id, range(1, 5));
        $this->transitions->delete($this->album, $photos);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();
        $this->archive->down = true;

        $this->artisan('ftdsk:purge-trash')->assertFailed();

        $this->assertNotNull($raw->refresh()->purged_at);
    }

    public function test_old_database_dumps_are_erased_but_never_the_newest(): void
    {
        $this->travelTo('2027-03-01 02:30:00 UTC');
        foreach (['20261201T013000Z', '20270110T013000Z', '20270228T013000Z'] as $at) {
            $this->archive->place('db/ftdsk-'.$at.'.dump.age', $at);
        }
        $this->archive->place('env/ftdsk-20261201T013000Z.env.age', 'env');

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('database dumps: 2')->assertSuccessful();
        $this->assertSame(['db/ftdsk-20270228T013000Z.dump.age', 'env/ftdsk-20261201T013000Z.env.age'], array_keys($this->archive->contents));

        $this->travel(100)->days();
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('database dumps: 0')->assertSuccessful();
    }

    public function test_zip_parts_that_cannot_hold_the_deleted_photo_stay(): void
    {
        config(['ftdsk.zip.max_files' => 3]);
        $photos = array_map(fn (string $name): Photo => $this->copied($name.'.jpg'), ['a', 'b', 'c', 'd', 'e', 'f', 'g']);
        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($this->album);
        $parts = ZipPart::query()->get();
        $this->assertSame([1, 2, 3], $parts->pluck('number')->unique()->sort()->values()->all());
        foreach ($parts as $part) {
            $this->originals->putContents($part->key, 'zip '.$part->number);
        }
        // „e“ – antros dalies viduryje.
        $this->transitions->delete($this->album, [$photos[4]->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('photos: 1')->assertSuccessful();

        foreach ($parts as $part) {
            $erased = $part->number === 2;
            $this->assertSame($erased, ! isset($this->originals->objects[$part->key]), 'part '.$part->number);
            $this->assertSame($erased ? 'stale' : 'building', $part->refresh()->state->value);
        }
    }

    public function test_leftovers_of_failed_database_dumps_are_erased_by_the_same_term(): void
    {
        $this->travelTo('2027-03-01 02:30:00 UTC');
        // Naujausia užbaigta kopija sena: ji lieka, o nebaigti failai jos nepakeičia.
        $this->archive->place('db/ftdsk-20261201T013000Z.dump.age', 'dump');
        $old = 'db/ftdsk-20261205T013000Z.dump.age.01JE0000000000000000000000.part';
        $fresh = 'db/ftdsk-20270228T013000Z.dump.age.01JN0000000000000000000000.part';
        $env = 'env/ftdsk-20261201T013000Z.env.age.01JE0000000000000000000000.part';
        foreach ([$old, $fresh, $env] as $path) {
            $this->archive->partials[] = ['path' => $path, 'bytes' => 1, 'modified' => null];
        }

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('database dumps: 1')->assertSuccessful();

        $this->assertSame([$fresh, $env], array_column($this->archive->partials, 'path'));
        $this->assertSame(['db/ftdsk-20261201T013000Z.dump.age'], array_keys($this->archive->contents));
    }

    public function test_database_dumps_rotate_even_when_erasing_of_the_trash_is_off(): void
    {
        $photo = $this->copied('a.jpg');
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travelTo('2027-03-01 02:30:00 UTC');
        foreach (['20261201T013000Z', '20270228T013000Z'] as $at) {
            $this->archive->place('db/ftdsk-'.$at.'.dump.age', $at);
        }
        config(['ftdsk.trash.purge_enabled' => false]);

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('database dumps: 1')->assertSuccessful();

        $this->assertArrayNotHasKey('db/ftdsk-20261201T013000Z.dump.age', $this->archive->contents);
        $this->assertArrayHasKey('db/ftdsk-20270228T013000Z.dump.age', $this->archive->contents);
        $this->assertNull($photo->refresh()->purged_at);
        $this->assertArrayHasKey($photo->original_key, $this->originals->objects);
        $this->assertArrayHasKey($photo->original_key, $this->archive->contents);
    }

    /** Apdorota nuotrauka su antra kopija. */
    private function copied(string $name): Photo
    {
        $photo = $this->uploaded($name);
        $this->archive->place($photo->original_key, $this->originals->contents[$photo->original_key]);
        $this->transitions->markArchived($photo, (string) $photo->sha256);

        return $photo->refresh()->load('previews');
    }
}
