<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Fotografas mato, kad dalies nuotraukų nepavyko apdoroti: kitaip albumas „failed“ atveju atrodytų tuščias.
 */
class AlbumProblemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_albums_list_counts_photos_that_failed_or_were_rejected(): void
    {
        $token = $this->signIn();
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($token), 'Vestuvės');
        $transitions = app(PhotoTransitions::class);

        $transitions->failProcessing($this->accepted($transitions, $album, 'broken.jpg'), 'Premature end of input file');
        $transitions->reject($this->accepted($transitions, $album, 'notes.jpg'), 'unknown file signature');
        $this->accepted($transitions, $album, 'fine.jpg');

        $this->asDevice($token)->get(route('app.albums'))
            ->assertOk()
            ->assertSee(__('ftdsk.albums.problems', ['count' => 2]));
    }

    public function test_an_album_without_problems_shows_no_such_note(): void
    {
        $token = $this->signIn();
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($token), 'Vestuvės');
        $this->accepted(app(PhotoTransitions::class), $album, 'fine.jpg');

        $this->asDevice($token)->get(route('app.albums'))
            ->assertOk()
            ->assertDontSee(Str::before(__('ftdsk.albums.problems', ['count' => 7]), '7'));
    }

    private function accepted(PhotoTransitions $transitions, $album, string $name): Photo
    {
        $photo = $transitions->startUpload($album, new DeclaredFile($name, 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);

        return $transitions->verifyUpload($photo);
    }
}
