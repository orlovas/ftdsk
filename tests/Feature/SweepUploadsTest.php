<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Šlavėjas (D-027): nuotraukos, kurių naršyklė nepatvirtino, o nuoroda nebegalioja.
 */
class SweepUploadsTest extends TestCase
{
    use RefreshDatabase;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
    }

    public function test_an_unconfirmed_upload_is_checked_once_its_url_has_expired(): void
    {
        $uploaded = $this->startUpload('uploaded.jpg', 1000);
        $missing = $this->startUpload('missing.jpg', 1000);
        $this->originals->put($uploaded->original_key, 1000);

        $this->travel(59)->minutes();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertSame(PhotoStatus::Uploading, $uploaded->refresh()->status);
        $this->assertSame(PhotoStatus::Uploading, $missing->refresh()->status);

        $this->travel(1)->minutes();
        $this->artisan('ftdsk:sweep-uploads')
            ->expectsOutput('processing: 1, failed: 1, unavailable: 0')
            ->assertSuccessful();

        $this->assertSame(PhotoStatus::Processing, $uploaded->refresh()->status);
        $this->assertSame(1000, $uploaded->bytes);
        $this->assertSame(PhotoStatus::Failed, $missing->refresh()->status);
        $this->assertSame(1000, $this->album->account->refresh()->bytes_originals);
    }

    public function test_a_blocked_album_keeps_its_unconfirmed_uploads_untouched(): void
    {
        $photo = $this->startUpload('uploaded.jpg', 1000);
        $this->originals->put($photo->original_key, 1000);
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();

        $this->travel(61)->minutes();
        $this->artisan('ftdsk:sweep-uploads')
            ->expectsOutput('processing: 0, failed: 0, unavailable: 0')
            ->assertSuccessful();

        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);

        $this->album->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
    }

    public function test_a_renewed_url_postpones_the_check(): void
    {
        $photo = $this->startUpload('slow.jpg', 1000);

        $this->travel(50)->minutes();
        app(PhotoTransitions::class)->extendUpload($photo, now()->addMinutes(60));

        $this->travel(30)->minutes();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);
    }

    public function test_an_unreachable_store_leaves_photos_for_the_next_run(): void
    {
        $photo = $this->startUpload('a.jpg', 1000);
        $this->originals->put($photo->original_key, 1000);
        $this->originals->down = true;

        $this->travel(2)->hours();
        $this->artisan('ftdsk:sweep-uploads')
            ->expectsOutput('processing: 0, failed: 0, unavailable: 1')
            ->assertFailed();

        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);

        $this->originals->down = false;
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
    }

    public function test_a_silent_store_does_not_hold_the_sweeper_past_its_time(): void
    {
        $photos = [$this->startUpload('a.jpg', 1000), $this->startUpload('b.jpg', 1000), $this->startUpload('c.jpg', 1000)];
        $this->originals->down = true;
        $this->travel(2)->hours();

        $this->artisan('ftdsk:sweep-uploads')->expectsOutput('processing: 0, failed: 0, unavailable: 3')->assertFailed();

        config(['ftdsk.upload.sweep_gives_up_minutes' => -1]);
        $this->artisan('ftdsk:sweep-uploads')->expectsOutput('processing: 0, failed: 0, unavailable: 1')->assertFailed();

        // Be klaidų laikas nestabdo: likusieji sutvarkomi visi.
        $this->originals->down = false;
        $this->artisan('ftdsk:sweep-uploads')->expectsOutput('processing: 0, failed: 3, unavailable: 0')->assertSuccessful();
        $this->assertSame(PhotoStatus::Failed, $photos[2]->refresh()->status);
    }

    public function test_the_sweeper_gives_up_before_its_next_run(): void
    {
        $this->assertLessThan((int) config('ftdsk.upload.sweep_every_minutes'), (int) config('ftdsk.upload.sweep_gives_up_minutes'));
    }

    public function test_the_sweeper_is_scheduled_every_fifteen_minutes(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, 'ftdsk:sweep-uploads'));

        $this->assertCount(1, $events);
        $this->assertSame('*/15 * * * *', $events->first()->expression);
    }

    private function startUpload(string $name, int $bytes): Photo
    {
        return app(PhotoTransitions::class)->startUpload(
            $this->album,
            new DeclaredFile($name, $bytes),
            now()->addMinutes((int) config('ftdsk.upload.url_ttl_minutes')),
        );
    }
}
