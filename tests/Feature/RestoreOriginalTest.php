<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Services\PhotoArchiver;
use App\Storage\ArchiveStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6d: originalo atkūrimas iš antros kopijos (3 priėmimo punktas) ant atminties saugyklų.
 */
class RestoreOriginalTest extends TestCase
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
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_an_original_deleted_by_hand_comes_back_under_the_same_key_with_the_same_sha256(): void
    {
        $photo = $this->copied();
        $key = $photo->original_key;
        $archivedAt = $photo->archived_at;
        $this->loseOriginal($photo);

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('key: '.$key)
            ->expectsOutput('restored and verified (SHA-256 matches the database)')
            ->assertSuccessful();

        $this->assertSame($photo->sha256, hash('sha256', $this->originals->contents[$key]));
        $this->assertSame(1, $this->originals->restores);
        $photo->refresh();
        $this->assertSame($key, $photo->original_key);
        $this->assertEquals($archivedAt, $photo->archived_at);
    }

    public function test_a_dry_run_checks_the_copy_and_writes_nothing(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id, '--dry-run' => true])
            ->expectsOutput('would restore: the object is missing, the second copy matches the database')
            ->assertSuccessful();

        $this->assertArrayNotHasKey($photo->original_key, $this->originals->objects);
    }

    public function test_an_object_that_is_there_is_left_alone(): void
    {
        $photo = $this->copied();

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('already in storage and matches the database, nothing written')
            ->assertSuccessful();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_different_object_under_the_key_is_reported_and_not_overwritten(): void
    {
        $photo = $this->copied();
        $this->originals->putContents($photo->original_key, 'kitas turinys');

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('the object in storage differs from the database, it was not overwritten')
            ->assertFailed();

        $this->assertSame('kitas turinys', $this->originals->contents[$photo->original_key]);
    }

    public function test_a_substituted_copy_is_never_written(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->archive->place($photo->original_key, random_bytes((int) $photo->bytes));

        foreach ([[], ['--dry-run' => true]] as $options) {
            $this->artisan('ftdsk:restore-original', ['photo' => $photo->id] + $options)
                ->expectsOutput('the second copy differs from the database, nothing written')
                ->assertFailed();
        }

        $this->assertArrayNotHasKey($photo->original_key, $this->originals->objects);
    }

    public function test_an_object_that_reads_back_different_after_writing_is_reported(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->originals->corruptNextRestore = true;

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('WRITTEN BUT WRONG: the new object differs from the database, remove it by hand before running again')
            ->assertFailed();
    }

    public function test_a_read_that_fails_after_writing_says_that_the_object_was_written(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->originals->downAfterRestore = true;

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('written but not verified, run again to check it')
            ->assertFailed();

        $this->assertSame(1, $this->originals->restores);
    }

    public function test_an_object_that_appears_just_before_writing_is_only_checked(): void
    {
        $photo = $this->copied();
        $body = $this->originals->contents[$photo->original_key];
        $this->loseOriginal($photo);
        $this->originals->appearsBeforeRestore = $body;

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('already in storage and matches the database, nothing written')
            ->assertSuccessful();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_short_read_is_an_outage_not_a_wrong_file(): void
    {
        $photo = $this->copied();
        // HEAD sako visą dydį, o perskaitoma mažiau.
        $this->originals->contents[$photo->original_key] = 'x';

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('storage did not answer, run again later')
            ->assertFailed();

        $this->loseOriginal($photo);
        $this->archive->place($photo->original_key, 'x');

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('storage did not answer, run again later')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_photo_without_a_checksum_is_refused_with_a_message(): void
    {
        $photo = $this->accepted('a.jpg', random_bytes(100));

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('cannot restore')
            ->assertFailed();
    }

    public function test_a_copy_that_the_database_knows_about_but_is_gone_is_called_out(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        unset($this->archive->contents[$photo->original_key]);

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('the database says a copy was made, but it is not there')
            ->assertFailed();
    }

    public function test_without_a_copy_there_is_nothing_to_restore(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->loseOriginal($photo);

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('the object is missing and there is no second copy')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_storage_that_does_not_answer_is_reported_and_nothing_is_written(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->archive->down = true;

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('storage did not answer, run again later')
            ->assertFailed();

        $this->archive->down = false;
        $this->originals->down = true;

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('storage did not answer, run again later')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_an_unknown_photo_is_refused(): void
    {
        $this->artisan('ftdsk:restore-original', ['photo' => 'nera'])
            ->expectsOutput('no such photo')
            ->assertFailed();
    }

    public function test_a_photo_past_the_trash_term_is_not_written_back(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days'))->days();
        $this->travel(1)->minutes();

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('past the trash term: it is erased or about to be, nothing written')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
        $this->assertArrayNotHasKey($photo->original_key, $this->originals->objects);
    }

    public function test_a_term_that_ends_while_the_copy_is_read_stops_the_write(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days') - 1)->days();
        $this->archive->onRead = function (): void {
            $this->travel(2)->days();
        };

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('past the trash term: it is erased or about to be, nothing written')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_gallery_past_the_trash_term_is_not_written_back(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        // Nuotrauka be deleted_at: įkėlimas, sutapęs su perkėlimu į šiukšlinę.
        $this->album->forceFill(['trashed_at' => now()])->save();
        $this->travel((int) config('ftdsk.trash.days') + 1)->days();

        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])
            ->expectsOutput('past the trash term: it is erased or about to be, nothing written')
            ->assertFailed();

        $this->assertSame(0, $this->originals->restores);
    }

    public function test_a_photo_still_in_the_trash_or_in_a_blocked_gallery_can_be_restored(): void
    {
        $photo = $this->copied();
        $this->loseOriginal($photo);
        $this->transitions->delete($this->album, [$photo->id]);
        $this->travel((int) config('ftdsk.trash.days') - 1)->days();
        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])->assertSuccessful();

        // Užblokuotos galerijos netrinamos (galimas įrodymas), todėl ir po termino atkurti galima.
        $this->loseOriginal($photo);
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->travel(10)->days();
        $this->artisan('ftdsk:restore-original', ['photo' => $photo->id])->assertSuccessful();

        $this->assertSame(2, $this->originals->restores);
    }

    private function copied(): Photo
    {
        $photo = $this->uploaded('a.jpg', 3000);
        app(PhotoArchiver::class)->archive($photo);

        return $photo->refresh();
    }

    /** Tai, ką žmogus padaro tiekėjo pulte: programa pati trinti nemoka. */
    private function loseOriginal(Photo $photo): void
    {
        unset($this->originals->objects[$photo->original_key], $this->originals->contents[$photo->original_key]);
    }
}
