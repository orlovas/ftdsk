<?php

namespace Tests\Feature;

use App\Enums\AlbumState;
use App\Models\Album;
use App\Models\Photo;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6c: albumo būsena „Dvi kopijos“ (D-123, B-02 invariantas 8) skaičiuojama iš archived_at (D-171).
 * „Visų“ nuotraukų apibrėžimas PROPOSED (Q-075): išskyrus failed, rejected ir deleted_at, ir nė viena uploading / processing.
 */
class AlbumStateTest extends TestCase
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

    public function test_ready_photos_without_a_second_copy_keep_the_album_ready(): void
    {
        $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');

        $this->assertSame(AlbumState::Ready, $this->stateOfAlbum());
    }

    public function test_the_album_has_two_copies_only_when_every_counted_photo_is_archived(): void
    {
        $first = $this->uploaded('a.jpg');
        $second = $this->uploaded('b.jpg');

        $this->archive($first);
        $this->assertSame(AlbumState::Ready, $this->stateOfAlbum());

        $this->archive($second);
        $this->assertSame(AlbumState::TwoCopies, $this->stateOfAlbum());
    }

    public function test_failed_rejected_and_deleted_photos_do_not_count(): void
    {
        $this->archive($this->uploaded('a.jpg'));
        $this->transitions->failProcessing($this->accepted('broken.jpg'), 'Premature end of input file');
        $this->transitions->reject($this->accepted('notes.jpg'), 'unknown file signature');
        $deleted = $this->uploaded('old.jpg');
        Photo::query()->whereKey($deleted->id)->update(['deleted_at' => now()]);

        $this->assertSame(AlbumState::TwoCopies, $this->stateOfAlbum());
    }

    public function test_a_photo_that_is_still_being_uploaded_or_processed_keeps_the_album_from_two_copies(): void
    {
        $this->archive($this->uploaded('a.jpg'));

        $this->accepted('processing.jpg');
        $this->assertSame(AlbumState::Processing, $this->stateOfAlbum());

        $this->transitions->startUpload($this->album, new DeclaredFile('uploading.jpg', 1000), now()->addHour());
        $this->assertSame(AlbumState::Uploading, $this->stateOfAlbum());
    }

    public function test_an_album_without_a_ready_photo_never_has_two_copies(): void
    {
        $this->assertNull($this->stateOfAlbum());

        $this->transitions->failProcessing($this->accepted('broken.jpg'), 'Premature end of input file');
        $this->assertNull($this->stateOfAlbum());
    }

    public function test_a_new_photo_without_a_copy_takes_the_album_back_to_ready(): void
    {
        $this->archive($this->uploaded('a.jpg'));
        $this->assertSame(AlbumState::TwoCopies, $this->stateOfAlbum());

        $this->uploaded('b.jpg');

        $this->assertSame(AlbumState::Ready, $this->stateOfAlbum());
    }

    public function test_the_albums_list_shows_the_same_words_for_every_state(): void
    {
        $photo = $this->uploaded('a.jpg');

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))
            ->assertOk()
            ->assertSee(__('ftdsk.status.ready'))
            ->assertDontSee(__('ftdsk.status.two_copies'));

        $this->archive($photo);

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))
            ->assertOk()
            ->assertSee('Dvi kopijos')
            ->assertSee(__('ftdsk.status.two_copies'))
            ->assertDontSee(__('ftdsk.status.ready'));
    }

    public function test_the_album_counts_the_same_photos_as_the_scope_that_alerts_and_commands_use(): void
    {
        $first = $this->uploaded('a.jpg');
        $second = $this->uploaded('b.jpg');
        $this->archive($first);

        $this->assertSame([$second->id], Photo::awaitingSecondCopy()->pluck('id')->all());
        $this->assertSame(1, (int) Album::withPhotoCounts()->findOrFail($this->album->id)->photos_unarchived);

        $this->archive($second);

        $this->assertSame([], Photo::awaitingSecondCopy()->pluck('id')->all());
        $this->assertSame(0, (int) Album::withPhotoCounts()->findOrFail($this->album->id)->photos_unarchived);
        $this->assertSame(AlbumState::TwoCopies, $this->stateOfAlbum());
    }

    public function test_the_state_words_are_the_four_from_the_invariants(): void
    {
        $this->assertSame(
            ['Keliama', 'Apdorojama', 'Paruošta', 'Dvi kopijos'],
            array_map(fn (AlbumState $state): string => $state->label(), AlbumState::cases()),
        );
    }

    private function archive(Photo $photo): void
    {
        $this->transitions->markArchived($photo, (string) $photo->sha256);
    }

    private function stateOfAlbum(): ?AlbumState
    {
        return Album::withPhotoCounts()->findOrFail($this->album->id)->state();
    }
}
