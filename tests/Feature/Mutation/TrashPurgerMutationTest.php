<?php

namespace Tests\Feature\Mutation;

use App\Enums\Plan;
use App\Models\Album;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Services\AlbumTrash;
use App\Services\RawTransitions;
use App\Services\TrashPurger;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

class TrashPurgerMutationTest extends TestCase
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

    public function test_dump_retention_sorts_unsorted_list_matches_exact_regex_and_exact_day_boundary(): void
    {
        $this->travelTo('2027-03-10 12:00:00 UTC');
        config(['ftdsk.trash.dump_days' => 10]);

        $inner = $this->archive;
        // Nustatomos kelios kopijos: atvirkštinė tvarka patikrina sort(), taip pat tiksli riba ir galūnės.
        $exactBoundary = 'db/ftdsk-20270301T120000Z.dump.age';
        $oneSecondNewer = 'db/ftdsk-20270301T120001Z.dump.age';
        $newest = 'db/ftdsk-20270310T110000Z.dump.age';
        $extraSuffix = 'db/ftdsk-20261201T013000Z.dump.age.bak';
        $extraPartSuffix = 'db/ftdsk-20261201T013000Z.dump.age.01JE0000000000000000000000.part.extra';

        foreach ([$exactBoundary, $oneSecondNewer, $newest, $extraSuffix] as $key) {
            $inner->place($key, $key);
        }
        $inner->partials[] = ['path' => $extraPartSuffix, 'bytes' => 1, 'modified' => null];

        $unsortedArchive = new class($inner) implements ArchiveStore
        {
            public function __construct(private FakeArchiveStore $inner) {}

            public function put(string $key, $source, string $sha256): void
            {
                $this->inner->put($key, $source, $sha256);
            }

            public function exists(string $key): bool
            {
                return $this->inner->exists($key);
            }

            public function files(string $directory): array
            {
                return array_reverse($this->inner->files($directory));
            }

            public function partialFiles(string $directory = ''): array
            {
                return $this->inner->partialFiles($directory);
            }

            public function read(string $key)
            {
                return $this->inner->read($key);
            }

            public function erase(string $key): void
            {
                $this->inner->erase($key);
            }
        };
        $this->app->instance(ArchiveStore::class, $unsortedArchive);

        $result = app(TrashPurger::class)->rotateDumps();

        $this->assertSame(['dumps' => 1, 'failed' => 0], $result);
        $this->assertArrayNotHasKey($exactBoundary, $inner->contents);
        $this->assertArrayHasKey($oneSecondNewer, $inner->contents);
        $this->assertArrayHasKey($newest, $inner->contents);
        $this->assertArrayHasKey($extraSuffix, $inner->contents);
        $this->assertSame([$extraPartSuffix], array_column($inner->partials, 'path'));
    }

    public function test_dump_listing_failure_logs_error_and_reports_count(): void
    {
        $this->archive->down = true;
        Log::spy();

        $this->assertSame(['dumps' => 0, 'failed' => 1], app(TrashPurger::class)->rotateDumps());
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Listing database dumps failed.', ['error' => 'The fake archive is down.']);
    }

    public function test_dump_erasing_failure_logs_error_and_reports_count(): void
    {
        $this->travelTo('2027-03-10 12:00:00 UTC');
        $oldKey = 'db/ftdsk-20260101T013000Z.dump.age';
        $this->archive->place($oldKey, 'old');
        $this->archive->place('db/ftdsk-20270309T013000Z.dump.age', 'new');

        $inner = $this->archive;
        $failEraseArchive = new class($inner) implements ArchiveStore
        {
            public function __construct(private FakeArchiveStore $inner) {}

            public function put(string $key, $source, string $sha256): void
            {
                $this->inner->put($key, $source, $sha256);
            }

            public function exists(string $key): bool
            {
                return $this->inner->exists($key);
            }

            public function files(string $directory): array
            {
                return $this->inner->files($directory);
            }

            public function partialFiles(string $directory = ''): array
            {
                return $this->inner->partialFiles($directory);
            }

            public function read(string $key)
            {
                return $this->inner->read($key);
            }

            public function erase(string $key): void
            {
                throw new ArchiveStoreUnavailable('dump erase failed');
            }
        };
        $this->app->instance(ArchiveStore::class, $failEraseArchive);
        Log::spy();

        $this->assertSame(['dumps' => 0, 'failed' => 1], app(TrashPurger::class)->rotateDumps());
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Erasing failed.', ['what' => 'dump '.$oldKey, 'error' => 'dump erase failed']);
    }

    public function test_unconfigured_archive_allows_unarchived_photos_but_logs_error_on_archived_photo(): void
    {
        config(['ftdsk.archive.host' => null]);

        $unarchived = $this->uploaded('unarchived.jpg');
        $archived = $this->uploaded('archived.jpg');
        $this->transitions->markArchived($archived, (string) $archived->sha256);
        $this->transitions->delete($this->album, [$unarchived->id, $archived->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        Log::spy();
        $result = app(TrashPurger::class)->purge();

        $this->assertSame(1, $result['photos']);
        $this->assertSame(1, $result['failed']);
        $this->assertNotNull($unarchived->refresh()->purged_at);
        $this->assertNull($archived->refresh()->purged_at);
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Erasing failed.', [
                'what' => 'photo '.$archived->id,
                'error' => 'A second copy exists, but ftdsk.archive.host is not set.',
            ]);
    }

    public function test_consecutive_failure_cap_and_reset_for_photos(): void
    {
        foreach (range(1, 7) as $i) {
            $photo = $this->copied('p'.$i.'.jpg');
            $this->transitions->delete($this->album, [$photo->id]);
        }
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $inner = $this->archive;
        $succeedOnceThenFailArchive = new class($inner) implements ArchiveStore
        {
            public int $eraseCalls = 0;

            public function __construct(private FakeArchiveStore $inner) {}

            public function put(string $key, $source, string $sha256): void
            {
                $this->inner->put($key, $source, $sha256);
            }

            public function exists(string $key): bool
            {
                return $this->inner->exists($key);
            }

            public function files(string $directory): array
            {
                return [];
            }

            public function partialFiles(string $directory = ''): array
            {
                return [];
            }

            public function read(string $key)
            {
                return $this->inner->read($key);
            }

            public function erase(string $key): void
            {
                $this->eraseCalls++;

                if ($this->eraseCalls > 1) {
                    throw new ArchiveStoreUnavailable('archive down after first');
                }

                $this->inner->erase($key);
            }
        };
        $this->app->instance(ArchiveStore::class, $succeedOnceThenFailArchive);

        $photoResult = app(TrashPurger::class)->purge();
        $this->assertSame(1, $photoResult['photos']);
        $this->assertSame(5, $photoResult['failed']);
        $this->assertSame(6, $succeedOnceThenFailArchive->eraseCalls);
    }

    public function test_consecutive_failure_cap_for_raw_files_and_skips_due_albums(): void
    {
        config(['ftdsk.archive.host' => null]);
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $raws = app(RawTransitions::class);
        $rawAlbum = $this->publishedAlbum('RawAlbum');

        foreach (range(1, 6) as $i) {
            $raw = $raws->startUpload($rawAlbum, 'r'.$i.'.cr3', 500, now()->addHour());
            $this->originals->put($raw->original_key, 500);
            $raws->confirmUpload($raw);
            $raws->delete($rawAlbum, [$raw->id]);
        }

        $emptyDueAlbum = Album::query()->create([
            'account_id' => $this->account->id,
            'slug' => 'empty-'.Str::lower(Str::random(6)),
            'title' => 'Empty',
        ]);
        app(AlbumTrash::class)->trash($emptyDueAlbum);

        $this->travel((int) config('ftdsk.trash.days') + 1)->days();
        $this->originals->down = true;
        Log::spy();

        $rawResult = app(TrashPurger::class)->purge();
        $this->assertSame(0, $rawResult['raw']);
        $this->assertSame(0, $rawResult['albums']);
        $this->assertSame(5, $rawResult['failed']);
        Log::shouldHaveReceived('error')
            ->times(5)
            ->withArgs(fn (string $msg, array $ctx): bool => $msg === 'Erasing failed.'
                && str_starts_with((string) ($ctx['what'] ?? ''), 'raw '));
    }

    public function test_purge_sums_albums_photos_zips_and_raw_and_handles_boundary_and_live_items_in_trashed_album(): void
    {
        config(['ftdsk.archive.host' => null, 'ftdsk.raw.expiry_purge_enabled' => true]);
        $this->account->forceFill(['plan' => Plan::Plus])->save();

        // 2 albumai su po 2 nuotraukas ir ZIP dalies tikslia riba.
        $album1 = $this->publishedAlbum('Album 1');
        $album2 = $this->publishedAlbum('Album 2');
        $a1p1 = $this->readyIn($album1, 'a1.jpg');
        $a1p2 = $this->readyIn($album1, 'a2.jpg');
        $a1p3 = $this->readyIn($album1, 'a3.jpg');
        $a2p1 = $this->readyIn($album2, 'b1.jpg');
        $a2p2 = $this->readyIn($album2, 'b2.jpg');

        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($album1);
        $part = ZipPart::query()->where('album_id', $album1->id)->firstOrFail();
        $this->assertSame(3, $part->last_seq);
        $this->originals->putContents($part->key, 'zip');

        $this->transitions->delete($album1, [$a1p3->id, $a1p1->id]);
        $this->transitions->delete($album2, [$a2p1->id, $a2p2->id]);

        // Trashed albumas su dar gyva nuotrauka ir gyvu RAW, ir dar vienas tuščias albumas su ZIP dalimi.
        $trashedAlbum = $this->publishedAlbum('Trashed');
        $livePhoto = $this->readyIn($trashedAlbum, 'live.jpg');
        $raws = app(RawTransitions::class);
        $liveRaw = $raws->startUpload($trashedAlbum, 'live.cr3', 500, now()->addHour());
        $this->originals->put($liveRaw->original_key, 500);
        $raws->confirmUpload($liveRaw);
        app(AlbumTrash::class)->trash($trashedAlbum);
        $trashedAt = $trashedAlbum->refresh()->trashed_at;
        $livePhoto->forceFill(['deleted_at' => null])->save();
        $liveRaw->forceFill(['deleted_at' => null])->save();

        $zipOnlyAlbum = $this->publishedAlbum('ZipOnly');
        $zipPhoto = $this->readyIn($zipOnlyAlbum, 'only.jpg');
        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($zipOnlyAlbum);
        $zipOnlyPart = ZipPart::query()->where('album_id', $zipOnlyAlbum->id)->firstOrFail();
        $this->originals->putContents($zipOnlyPart->key, 'zip only');
        $this->transitions->delete($zipOnlyAlbum, [$zipPhoto->id]);
        app(AlbumTrash::class)->trash($zipOnlyAlbum);
        $zipOnlyAlbum->forceFill(['trashed_at' => now()])->save();

        // Papildomas pasenęs RAW pagal Free plano pabaigą.
        $expiredRaw = $raws->startUpload($this->album, 'expired.cr3', 500, now()->addHour());
        $this->originals->put($expiredRaw->original_key, 500);
        $raws->confirmUpload($expiredRaw);
        $this->account->plan = Plan::Free;
        $this->account->save();

        $this->travel(max((int) config('ftdsk.trash.days'), (int) config('ftdsk.raw.erase_after_days')) + 2)->days();

        $result = app(TrashPurger::class)->purge();

        $this->assertSame(6, $result['photos']);
        $this->assertSame(2, $result['raw']);
        $this->assertSame(2, $result['albums']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame('stale', $part->refresh()->state->value);
        $this->assertArrayNotHasKey($part->key, $this->originals->objects);
        $this->assertSame('stale', $zipOnlyPart->refresh()->state->value);
        $this->assertArrayNotHasKey($zipOnlyPart->key, $this->originals->objects);
        $this->assertEquals($trashedAt, $livePhoto->refresh()->deleted_at);
        $this->assertEquals($trashedAt, $liveRaw->refresh()->deleted_at);
        $this->assertNotNull($a1p3->refresh()->purged_at);
        $this->assertNotNull($expiredRaw->refresh()->purged_at);
    }

    public function test_zip_erase_failure_logs_zip_prefix_and_returns_zero_photos(): void
    {
        config(['ftdsk.archive.host' => null]);
        $p1 = $this->readyIn($this->album, 'z1.jpg');
        $this->travel(2)->hours();
        app(ZipReconciler::class)->reconcile($this->album);
        $part = ZipPart::query()->where('album_id', $this->album->id)->firstOrFail();
        $this->originals->putContents($part->key, 'zip');
        $this->transitions->delete($this->album, [$p1->id]);
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $this->originals->down = true;
        Log::spy();

        $result = app(TrashPurger::class)->purge();

        $this->assertSame(0, $result['photos']);
        $this->assertSame(1, $result['failed']);
        $this->assertNull($p1->refresh()->purged_at);
        Log::shouldHaveReceived('error')
            ->once()
            ->with('Erasing failed.', ['what' => 'zip '.$this->album->id, 'error' => 'The fake store is down.']);
    }

    private function copied(string $name): Photo
    {
        $photo = $this->uploaded($name);
        $this->archive->place($photo->original_key, $this->originals->contents[$photo->original_key]);
        $this->transitions->markArchived($photo, (string) $photo->sha256);

        return $photo->refresh()->load('previews');
    }

    private function readyIn(Album $album, string $name): Photo
    {
        $savedAlbum = $this->album;
        $this->album = $album;
        try {
            return $this->uploaded($name);
        } finally {
            $this->album = $savedAlbum;
        }
    }
}
