<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\AlbumTrash;
use App\Services\Quota;
use App\Services\RawTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * RAW šiukšlinė ir stryimas (Q-102, D-358, D-364): 14 dienų galima atkurti, fiziškai trina tik TrashPurger ir tik tai,
 * kas ištrinta.
 */
class RawTrashTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    private Account $account;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        // Antros saugyklos čia nėra: RAW jos neturi, o duomenų bazės kopijų valymą tikrina TrashPurgeTest.
        config(['ftdsk.trash.purge_enabled' => true, 'ftdsk.archive.host' => null]);
        $this->account = new Account(['plan' => Plan::Plus]);
        $this->account->forceFill(['slug' => 'raw-'.Str::lower(Str::random(8)), 'bytes_originals' => 0])->save();
        $this->album = $this->album();
    }

    public function test_deleted_files_free_the_quota_and_other_albums_are_not_touched(): void
    {
        $mine = $this->ready($this->album);
        $other = $this->ready($this->album());

        $this->assertSame(1, $this->raw()->delete($this->album, [$mine->id, $other->id]));

        $this->assertNotNull($mine->refresh()->deleted_at);
        $this->assertNull($other->refresh()->deleted_at);
        $this->assertSame(self::MB, (new Quota)->rawUsedBytes($this->account));
    }

    public function test_a_deleted_file_comes_back_within_the_term_only(): void
    {
        $raw = $this->ready($this->album);
        $this->raw()->delete($this->album, [$raw->id]);
        $this->travel(13)->days();

        $this->assertSame(1, $this->raw()->restore($this->album, [$raw->id]));
        $this->assertNull($raw->refresh()->deleted_at);

        $this->raw()->delete($this->album, [$raw->id]);
        $this->travel(15)->days();

        $this->assertSame(0, $this->raw()->restore($this->album, [$raw->id]));
    }

    public function test_an_upload_that_never_finished_is_not_restored_by_hand(): void
    {
        $raw = $this->raw()->startUpload($this->album, 'a.cr3', self::MB, now()->addHour());
        $this->raw()->delete($this->album, [$raw->id]);

        $this->assertSame(0, $this->raw()->restore($this->album, [$raw->id]));
    }

    public function test_restoring_over_the_quota_changes_nothing(): void
    {
        $raw = $this->ready($this->album);
        $this->raw()->delete($this->album, [$raw->id]);
        $this->account->forceFill(['raw_quota_bytes' => self::MB])->save();
        $this->ready($this->album);

        try {
            $this->raw()->restore($this->album, [$raw->id]);
            $this->fail('Turėjo netilpti.');
        } catch (QuotaExceeded) {
            $this->assertNotNull($raw->refresh()->deleted_at);
        }
    }

    public function test_after_plus_ends_what_was_stored_can_still_be_restored(): void
    {
        $raw = $this->ready($this->album);
        $this->raw()->delete($this->album, [$raw->id]);
        $this->account->forceFill(['plan' => Plan::Free])->save();

        $this->assertSame(1, $this->raw()->restore($this->album, [$raw->id]));
    }

    public function test_a_gallery_takes_its_raw_files_to_the_trash_and_back(): void
    {
        $earlier = $this->ready($this->album);
        $this->raw()->delete($this->album, [$earlier->id]);
        $this->travel(1)->minutes();
        $kept = $this->ready($this->album);
        $uploading = $this->raw()->startUpload($this->album, 'u.cr3', self::MB, now()->addHour());
        $trash = $this->app->make(AlbumTrash::class);

        $trash->trash($this->album);

        $this->assertNotNull($kept->refresh()->deleted_at);
        $this->assertNotNull($uploading->refresh()->deleted_at);
        $this->assertSame(0, (new Quota)->rawUsedBytes($this->account));

        $this->assertTrue($trash->restore($this->album->refresh()));

        $this->assertNull($kept->refresh()->deleted_at);
        $this->assertNull($uploading->refresh()->deleted_at);
        $this->assertNotNull($earlier->refresh()->deleted_at);
    }

    public function test_only_files_deleted_longer_than_the_term_are_erased(): void
    {
        $live = $this->ready($this->album);
        $old = $this->ready($this->album);
        $this->raw()->delete($this->album, [$old->id]);
        $this->travel(15)->days();
        $fresh = $this->ready($this->album);
        $this->raw()->delete($this->album, [$fresh->id]);

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('RAW files: 1')->assertSuccessful();

        $this->assertNotNull($old->refresh()->purged_at);
        $this->assertArrayNotHasKey($old->original_key, $this->originals->objects);
        $this->assertArrayHasKey($live->original_key, $this->originals->objects);
        $this->assertArrayHasKey($fresh->original_key, $this->originals->objects);
        $this->assertNull($fresh->refresh()->purged_at);
    }

    public function test_the_switch_stops_raw_erasing_too_and_the_dry_run_counts_it(): void
    {
        $raw = $this->ready($this->album);
        $this->raw()->delete($this->album, [$raw->id]);
        $this->travel(15)->days();
        config(['ftdsk.trash.purge_enabled' => false]);

        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->artisan('ftdsk:purge-trash --dry-run')->expectsOutputToContain('RAW files: 1')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
        $this->assertNull($raw->refresh()->purged_at);
    }

    public function test_a_blocked_gallery_keeps_its_raw_files(): void
    {
        $raw = $this->ready($this->album);
        $this->raw()->delete($this->album, [$raw->id]);
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->travel(15)->days();

        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
    }

    public function test_a_gallery_is_gone_only_when_its_raw_files_are_gone(): void
    {
        $raw = $this->ready($this->album);
        $this->app->make(AlbumTrash::class)->trash($this->album);
        $this->travel(15)->days();
        $this->originals->down = true;

        $this->artisan('ftdsk:purge-trash')->assertFailed();
        $this->assertNull($this->album->refresh()->purged_at);
        $this->assertNull($raw->refresh()->purged_at);

        $this->originals->down = false;
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertNotNull($this->album->refresh()->purged_at);
        $this->assertNotNull($raw->refresh()->purged_at);
    }

    public function test_a_restored_file_never_takes_the_name_of_a_newer_one(): void
    {
        $old = $this->ready($this->album, 'IMG.CR3');
        $xmp = $this->ready($this->album, 'IMG.CR3.xmp');
        $this->raw()->delete($this->album, [$old->id, $xmp->id]);
        $new = $this->ready($this->album, 'IMG.CR3');

        $this->assertSame(2, $this->raw()->restore($this->album, [$old->id, $xmp->id]));

        $this->assertSame('IMG.CR3', $new->refresh()->original_name);
        $this->assertSame('IMG [2].CR3', $old->refresh()->original_name);
        // Sidecar lieka su savo kadru, nors jo paties vardas buvo laisvas.
        $this->assertSame('IMG [2].CR3.xmp', $xmp->refresh()->original_name);
        $this->assertArrayHasKey($old->original_key, $this->originals->objects);
    }

    public function test_two_deleted_files_of_one_name_come_back_apart(): void
    {
        $first = $this->ready($this->album, 'a.cr3');
        $this->raw()->delete($this->album, [$first->id]);
        $second = $this->ready($this->album, 'a.cr3');
        $this->raw()->delete($this->album, [$second->id]);

        $this->raw()->restore($this->album, [$first->id, $second->id]);

        $names = [$first->refresh()->original_name, $second->refresh()->original_name];
        sort($names);
        $this->assertSame(['a [2].cr3', 'a.cr3'], $names);
    }

    public function test_refused_and_abandoned_uploads_are_erased_after_the_term(): void
    {
        $abandoned = $this->raw()->startUpload($this->album, 'a.cr3', self::MB, now()->addHour());
        $this->originals->put($abandoned->original_key, self::MB);
        $this->travel(2)->hours();
        $this->raw()->abandon($abandoned, now());
        $refused = $this->ready($this->album);
        $this->raw()->reject($refused, str_repeat('0', 64));
        $this->travel(15)->days();

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('RAW files: 2')->assertSuccessful();

        $this->assertSame([], $this->originals->objects);
    }

    public function test_a_refused_file_does_not_come_back_with_its_gallery(): void
    {
        $refused = $this->ready($this->album);
        $trash = $this->app->make(AlbumTrash::class);
        $this->freezeSecond();
        $this->raw()->reject($refused, str_repeat('0', 64));
        $trash->trash($this->album);

        $trash->restore($this->album->refresh());

        $this->assertNotNull($refused->refresh()->deleted_at);
    }

    public function test_a_gallery_whose_raw_files_do_not_fit_stays_in_the_trash_whole(): void
    {
        $raw = $this->ready($this->album);
        $trash = $this->app->make(AlbumTrash::class);
        $trash->trash($this->album);
        $this->account->forceFill(['raw_quota_bytes' => self::MB])->save();
        $this->ready($this->album());

        try {
            $trash->restore($this->album->refresh());
            $this->fail('Turėjo netilpti.');
        } catch (QuotaExceeded $e) {
            $this->assertTrue($e->raw);
        }

        $this->assertNotNull($this->album->refresh()->trashed_at);
        $this->assertNotNull($raw->refresh()->deleted_at);
    }

    private function album(): Album
    {
        return Album::query()->create(['account_id' => $this->account->id, 'slug' => 'a-'.Str::lower(Str::random(8)), 'title' => 'RAW'])->refresh();
    }

    private function ready(Album $album, ?string $name = null): RawFile
    {
        $raw = $this->raw()->startUpload($album, $name ?? Str::random(6).'.cr3', self::MB, now()->addHour());
        $this->originals->put($raw->original_key, self::MB);

        return $this->raw()->confirmUpload($raw);
    }

    private function raw(): RawTransitions
    {
        return $this->app->make(RawTransitions::class);
    }
}
