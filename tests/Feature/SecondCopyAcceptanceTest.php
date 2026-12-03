<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\AlbumState;
use App\Jobs\ArchiveOriginal;
use App\Models\Album;
use App\Models\Photo;
use App\Services\ArchiveProblems;
use App\Services\PhotoArchiver;
use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6c: priėmimo scenarijai nuo galo iki galo. Eilės darbuotoją čia vaidina worker(): jis vykdo ArchiveOriginal
 * taip, kaip eilė (handle, o išimtis – į failed()). Tikro SFTP ir Telegram nėra: FakeArchiveStore ir FakeAlertChannel.
 */
class SecondCopyAcceptanceTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeArchiveStore $archive;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();

        $this->archive = new FakeArchiveStore;
        $this->channel = new FakeAlertChannel;
        $this->app->instance(ArchiveStore::class, $this->archive);
        $this->app->instance(AlertChannel::class, $this->channel);
        config(['ftdsk.archive.copy.enabled' => true]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_a_substituted_byte_in_the_copy_leaves_archived_at_empty_and_an_alert_arrives(): void
    {
        $photo = $this->uploaded('a.jpg', 3000);
        $this->archive->corruptNextWrite = true;

        $this->worker($photo);

        $this->assertNull($photo->refresh()->archived_at);
        $this->assertSame([], $this->archive->contents);

        $this->artisan('ftdsk:check-second-copy')
            ->expectsOutput('checksum mismatches: 1')
            ->expectsOutput('mismatch alert: sent')
            ->assertSuccessful();

        $this->assertCount(1, $this->channel->messages);
        $this->assertStringContainsString('checksum mismatch', $this->channel->messages[0]);
        $this->assertStringContainsString($photo->id.' (ArchiveMismatch', $this->channel->messages[0]);

        // Tikrinimas kartojamas, o epizodas tas pats: daugiau nieko nesiunčiama.
        $this->artisan('ftdsk:check-second-copy')->expectsOutput('mismatch alert: open')->assertSuccessful();
        $this->assertCount(1, $this->channel->messages);
    }

    public function test_the_copy_is_made_after_the_pause_and_the_mismatch_alert_recovers(): void
    {
        $photo = $this->uploaded('a.jpg', 3000);
        $this->archive->corruptNextWrite = true;
        $this->worker($photo);
        $this->artisan('ftdsk:check-second-copy')->assertSuccessful();

        // Kita „pūga“: 6 val. pauzei pasibaigus komanda nuotrauką pastato iš naujo ir šįkart kopija sutampa.
        $this->travel(7)->hours();
        $this->artisan('ftdsk:archive-originals')->assertSuccessful();
        $this->worker($photo);

        $this->assertNotNull($photo->refresh()->archived_at);
        $this->artisan('ftdsk:check-second-copy')->expectsOutput('mismatch alert: recovered')->assertSuccessful();
        $this->assertStringStartsWith('ftdsk OK:', $this->channel->messages[array_key_last($this->channel->messages)]);
    }

    public function test_an_archive_store_down_for_three_hours_gives_one_alert_and_the_queue_catches_up_by_itself(): void
    {
        // Laikas sustabdomas: visos trys „paruoštos“ tą pačią sekundę. Kitaip, įkėlimui peržengus sekundės ribą,
        // aštuntame cikle (lygiai 2 val.) senesnės jau būtų pavėlavusios, o paskutinė dar ne, ir žinutėje būtų 2, ne 3.
        $this->freezeSecond();
        $photos = [$this->uploaded('a.jpg'), $this->uploaded('b.jpg'), $this->uploaded('c.jpg')];
        $this->archive->down = true;

        // 3 valandos, tikrinama kas 15 min. kaip tvarkaraštyje.
        for ($tick = 0; $tick < 12; $tick++) {
            $this->travel(15)->minutes();
            $this->tick($photos);
        }

        $this->assertCount(1, $this->channel->messages, 'One episode, one alert.');
        $this->assertStringContainsString('second copy missing', $this->channel->messages[0]);
        $this->assertStringContainsString('3 ready photo(s)', $this->channel->messages[0]);
        $this->assertSame(0, Photo::query()->whereNotNull('archived_at')->count());

        // Saugykla atsigavo: niekas nieko nedaro rankomis, vienas įprastas ciklas viską nukopijuoja.
        $this->archive->down = false;
        // Su atsarga: kopijavimo jungiklis (15 min.) tikrai jau užsidaręs.
        $this->travel(16)->minutes();
        $this->tick($photos);

        $this->assertSame(3, Photo::query()->whereNotNull('archived_at')->count());
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk OK:', $this->channel->messages[1]);
    }

    public function test_the_album_shows_two_copies_when_every_photo_has_archived_at(): void
    {
        $first = $this->uploaded('a.jpg');
        $second = $this->uploaded('b.jpg');

        $this->worker($first);

        $this->assertSame(AlbumState::Ready, $this->stateOfAlbum());

        $this->worker($second);

        $this->assertSame(AlbumState::TwoCopies, $this->stateOfAlbum());
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()->assertSee('Dvi kopijos');
    }

    public function test_nothing_is_sent_and_nothing_is_checked_when_copying_is_off(): void
    {
        config(['ftdsk.archive.copy.enabled' => false]);
        $this->uploaded('a.jpg');
        $this->travel(5)->hours();

        $this->artisan('ftdsk:check-second-copy')
            ->expectsOutputToContain('copying is off (ARCHIVE_COPY_ENABLED=false), nothing sent')
            ->assertSuccessful();

        $this->assertSame([], $this->channel->messages);
    }

    public function test_a_check_for_one_album_or_a_dry_run_sends_nothing(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(5)->hours();

        $this->artisan('ftdsk:check-second-copy', ['--album' => $this->album->id])
            ->expectsOutput('waiting for a second copy: 1')
            ->expectsOutput('waiting longer than 120 min: 1')
            ->expectsOutput('nothing sent (--album)')
            ->assertSuccessful();
        $this->artisan('ftdsk:check-second-copy', ['--dry-run' => true])->expectsOutput('nothing sent (--dry-run)')->assertSuccessful();

        $this->assertSame([], $this->channel->messages);
    }

    public function test_the_command_shows_the_numbers_that_go_into_the_alert(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(3)->hours();

        $this->artisan('ftdsk:check-second-copy')
            ->expectsOutput('waiting for a second copy: 1')
            ->expectsOutput('waiting longer than 120 min: 1')
            ->expectsOutput('stale alert: sent')
            ->assertSuccessful();

        $this->assertStringContainsString('1 ready photo(s)', $this->channel->messages[0]);
        $this->assertStringContainsString('Waiting in total: 1', $this->channel->messages[0]);
    }

    public function test_in_production_a_warning_says_when_alerts_only_go_to_the_log(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.alerts.driver' => 'log']);
        $this->uploaded('a.jpg');

        $this->artisan('ftdsk:check-second-copy')
            ->expectsOutputToContain('alerts go to the log only (ALERTS_DRIVER=log), nobody will be notified')
            ->assertSuccessful();
    }

    public function test_a_badly_configured_alert_channel_does_not_stop_the_copy_command_or_the_numbers(): void
    {
        $this->uploaded('a.jpg');
        $this->app->forgetInstance(AlertChannel::class);
        config(['ftdsk.alerts.driver' => 'carrier-pigeon']);

        $this->artisan('ftdsk:archive-originals')->expectsOutput('queued: 1')->assertSuccessful();
        $this->artisan('ftdsk:check-second-copy', ['--dry-run' => true])
            ->expectsOutput('waiting for a second copy: 1')
            ->assertSuccessful();
    }

    public function test_a_message_that_cannot_be_delivered_makes_the_command_fail_so_that_it_is_seen(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        $this->channel->down = true;

        $this->artisan('ftdsk:check-second-copy')->expectsOutput('stale alert: failed')->assertFailed();
    }

    public function test_the_schedule_runs_every_fifteen_minutes_and_only_when_enabled(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:check-second-copy'));

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->filtersPass($this->app));

        config(['ftdsk.archive.copy.enabled' => false]);

        $this->assertFalse($event->filtersPass($this->app));
    }

    /**
     * Vienas darbuotojo žingsnis: vykdo užduotį kaip eilė, o išimtį atiduoda failed().
     */
    private function worker(Photo $photo): void
    {
        $job = (new ArchiveOriginal($photo->id))->withFakeQueueInteractions();

        try {
            $job->handle(app(PhotoArchiver::class), app(ArchiveProblems::class));
        } catch (ArchiveMismatch $exception) {
            $job->failed($exception);
        }
    }

    /**
     * Vienas tvarkaraščio ciklas: komanda parenka nuotraukas, darbuotojas jas kopijuoja, tada tikrinama.
     *
     * @param  list<Photo>  $photos
     */
    private function tick(array $photos): void
    {
        $this->artisan('ftdsk:archive-originals')->assertSuccessful();

        foreach ($photos as $photo) {
            if ($photo->refresh()->archived_at === null && ! app(ArchiveProblems::class)->paused($photo->id)) {
                $this->worker($photo);
            }
        }

        $this->artisan('ftdsk:check-second-copy')->assertSuccessful();
    }

    private function stateOfAlbum(): ?AlbumState
    {
        return Album::withPhotoCounts()->findOrFail($this->album->id)->state();
    }
}
