<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Alerts\SecondCopyMonitor;
use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Services\ArchiveProblems;
use App\Storage\ArchiveMismatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeAlertChannel;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 6c: perspėjimai apie antrą kopiją (D-036, D-172). Telegram čia nėra: kanalas – FakeAlertChannel.
 */
class SecondCopyMonitorTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        config(['ftdsk.archive.copy.enabled' => true]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_only_ready_undeleted_photos_without_a_copy_are_waiting(): void
    {
        $waiting = $this->uploaded('a.jpg');
        $archived = $this->uploaded('b.jpg');
        $this->transitions->markArchived($archived, (string) $archived->sha256);
        $deleted = $this->uploaded('c.jpg');
        $deleted->forceFill(['deleted_at' => now()])->save();
        $this->accepted('d.jpg');
        $failed = $this->accepted('e.jpg');
        $failed->forceFill(['status' => PhotoStatus::Failed])->save();

        $this->assertSame([$waiting->id], $this->monitor()->waiting()->pluck('id')->all());
        $this->assertSame(1, $this->monitor()->snapshot()->pending);
    }

    public function test_a_photo_is_stale_from_the_time_its_previews_were_made_not_from_its_last_change(): void
    {
        $old = $this->uploaded('old.jpg');
        $this->travel(3)->hours();
        $this->uploaded('fresh.jpg');
        // Vėlesnis updated_at senos nuotraukos „senesne“ nepadaro ir „šviežesne“ nepadaro.
        $old->forceFill(['width' => 1])->save();

        $snapshot = $this->monitor()->snapshot();

        $this->assertSame(2, $snapshot->pending);
        $this->assertSame(1, $snapshot->stale);
        $this->assertSame(120, $snapshot->staleAfterMinutes);
        $this->assertSame(3, (int) round($snapshot->oldestReadySince?->diffInHours(now(), true) ?? -1));
    }

    public function test_without_previews_the_time_of_the_last_change_is_used(): void
    {
        $photo = $this->accepted('x.jpg');
        Photo::query()->whereKey($photo->id)->update(['status' => PhotoStatus::Ready, 'sha256' => str_repeat('ab', 32)]);
        $this->travel(3)->hours();

        $this->assertSame(1, $this->monitor()->snapshot()->stale);
    }

    public function test_nothing_is_sent_while_photos_are_within_the_allowed_time(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(119)->minutes();

        $this->assertSame(['stale' => 'quiet', 'mismatch' => 'quiet'], $this->monitor()->check());
        $this->assertSame([], $this->channel->messages);
    }

    public function test_one_episode_gives_one_alert_a_reminder_after_the_interval_and_one_recovery(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->travel(121)->minutes();

        $this->assertSame('sent', $this->monitor()->check()['stale']);

        // Tikrinama kas 15 min. 11 valandų: daugiau nė vienos žinutės.
        for ($i = 0; $i < 44; $i++) {
            $this->travel(15)->minutes();
            $this->assertSame('open', $this->monitor()->check()['stale']);
        }

        $this->assertCount(1, $this->channel->messages);
        $this->assertStringContainsString('second copy missing', $this->channel->messages[0]);
        $this->assertStringContainsString('1 ready photo(s)', $this->channel->messages[0]);
        $this->assertStringContainsString('2 h', $this->channel->messages[0]);

        $this->travel(61)->minutes();
        $this->assertSame('reminded', $this->monitor()->check()['stale']);
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringStartsWith('REMINDER (open since ', $this->channel->messages[1]);

        // Ir primenimas laukia visą intervalą.
        $this->travel(15)->minutes();
        $this->assertSame('open', $this->monitor()->check()['stale']);

        $this->transitions->markArchived($photo, (string) $photo->sha256);

        $this->assertSame('recovered', $this->monitor()->check()['stale']);
        $this->assertCount(3, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk OK:', $this->channel->messages[2]);
        $this->assertSame('quiet', $this->monitor()->check()['stale']);
        $this->assertCount(3, $this->channel->messages);
    }

    public function test_a_new_episode_after_a_recovery_is_announced_again(): void
    {
        $first = $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        $this->monitor()->check();
        $this->transitions->markArchived($first, (string) $first->sha256);
        $this->monitor()->check();

        $this->uploaded('b.jpg');
        $this->travel(3)->hours();

        $this->assertSame('sent', $this->monitor()->check()['stale']);
        $this->assertCount(3, $this->channel->messages);
    }

    public function test_a_message_that_could_not_be_sent_is_tried_again_and_not_counted_as_sent(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        $this->channel->down = true;

        $this->assertSame('failed', $this->monitor()->check()['stale']);
        $this->assertSame('failed', $this->monitor()->check()['stale']);
        $this->assertSame([], $this->channel->messages);

        $this->channel->down = false;

        $this->assertSame('sent', $this->monitor()->check()['stale']);
        $this->assertSame('open', $this->monitor()->check()['stale']);
        $this->assertCount(1, $this->channel->messages);
    }

    public function test_a_recovery_that_could_not_be_sent_is_tried_again(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        $this->monitor()->check();
        $this->transitions->markArchived($photo, (string) $photo->sha256);
        $this->channel->down = true;

        $this->assertSame('failed', $this->monitor()->check()['stale']);

        $this->channel->down = false;

        $this->assertSame('recovered', $this->monitor()->check()['stale']);
        $this->assertCount(2, $this->channel->messages);
    }

    public function test_nothing_is_checked_or_sent_while_copying_is_off(): void
    {
        config(['ftdsk.archive.copy.enabled' => false]);
        $photo = $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        app(ArchiveProblems::class)->record($photo->id, ArchiveMismatch::class, 'x');

        $this->assertSame(['stale' => 'disabled', 'mismatch' => 'disabled'], $this->monitor()->check());
        $this->assertSame([], $this->channel->messages);
    }

    public function test_a_checksum_mismatch_is_announced_at_once_and_separately_from_the_missing_copy(): void
    {
        $photo = $this->uploaded('a.jpg');
        app(ArchiveProblems::class)->record($photo->id, ArchiveMismatch::class, 'Copy differs');

        $this->assertSame(['stale' => 'quiet', 'mismatch' => 'sent'], $this->monitor()->check());
        $this->assertSame(['stale' => 'quiet', 'mismatch' => 'open'], $this->monitor()->check());
        $this->assertCount(1, $this->channel->messages);
        $this->assertStringContainsString('checksum mismatch', $this->channel->messages[0]);
        $this->assertStringContainsString($photo->id.' (ArchiveMismatch', $this->channel->messages[0]);
        $this->assertStringContainsString('archived_at was NOT set', $this->channel->messages[0]);

        // Po 2 val. ta pati nuotrauka antro, „nėra kopijos“, perspėjimo nebesukelia: ji jau pranešta kaip neatitikimas.
        $this->travel(3)->hours();
        $this->assertSame(['stale' => 'quiet', 'mismatch' => 'open'], $this->monitor()->check());
        $this->assertCount(1, $this->channel->messages);
        $this->assertSame(1, $this->monitor()->snapshot()->pending);
        $this->assertSame(0, $this->monitor()->snapshot()->stale);
    }

    public function test_a_photo_that_waits_for_another_reason_is_still_reported_as_missing_its_copy(): void
    {
        $broken = $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        app(ArchiveProblems::class)->record($broken->id, ArchiveMismatch::class, 'x');
        $this->travel(3)->hours();

        $this->assertSame(['stale' => 'sent', 'mismatch' => 'sent'], $this->monitor()->check());
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringContainsString('1 ready photo(s)', $this->channel->messages[0].$this->channel->messages[1]);
        $this->assertStringContainsString('Waiting in total: 2 (photos with a checksum mismatch are reported separately).', $this->channel->messages[0].$this->channel->messages[1]);
    }

    public function test_reading_the_numbers_changes_nothing_and_a_single_album_only_shows_its_own(): void
    {
        $problems = app(ArchiveProblems::class);
        $here = $this->uploaded('a.jpg');
        $other = $this->publishedAlbum('Krikštynos');
        $there = $this->uploaded('b.jpg');
        Photo::query()->whereKey($there->id)->update(['album_id' => $other->id]);
        $problems->record($here->id, ArchiveMismatch::class, 'x');
        $problems->record($there->id, ArchiveMismatch::class, 'y');
        $this->transitions->markArchived($here, (string) $here->sha256);

        // Skaitymas neišima gavusios kopiją nuotraukos iš sąrašo: tai daro tik check().
        $this->assertSame([$there->id], array_keys($this->monitor()->snapshot()->mismatches));
        $this->assertSame([$here->id, $there->id], array_keys($problems->mismatches()));

        $this->assertSame([], $this->monitor()->snapshot((string) $this->album->id)->mismatches);
        $this->assertSame(1, $this->monitor()->snapshot((string) $other->id)->pending);
        $this->assertSame([$there->id], array_keys($this->monitor()->snapshot((string) $other->id)->mismatches));

        $this->monitor()->check();

        $this->assertSame([$there->id], array_keys($problems->mismatches()));
    }

    public function test_a_badly_configured_channel_does_not_break_reading_the_numbers_and_is_reported_as_a_failure(): void
    {
        $photo = $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        app(ArchiveProblems::class)->record($photo->id, ArchiveMismatch::class, 'x');
        $this->travel(3)->hours();
        $this->app->forgetInstance(AlertChannel::class);
        config(['ftdsk.alerts.driver' => 'carrier-pigeon']);
        Log::spy();

        $this->assertSame(1, $this->monitor()->snapshot()->stale);
        // Abu perspėjimai pabandomi ir abu nepavyksta; nė vienas neišmeta išimties ir nepažymimas kaip išsiųstas.
        $this->assertSame(['stale' => 'failed', 'mismatch' => 'failed'], $this->monitor()->check());
        Log::shouldHaveReceived('error')->twice();

        // Kai nustatymas ištaisomas, kitas tikrinimas abu išsiunčia.
        $this->app->instance(AlertChannel::class, $this->channel);
        config(['ftdsk.alerts.driver' => 'log']);

        $this->assertSame(['stale' => 'sent', 'mismatch' => 'sent'], $this->monitor()->check());
    }

    public function test_a_photo_that_got_its_copy_or_was_deleted_leaves_the_list_and_the_alert_recovers(): void
    {
        $problems = app(ArchiveProblems::class);
        $copied = $this->uploaded('a.jpg');
        $deleted = $this->uploaded('b.jpg');
        $problems->record($copied->id, ArchiveMismatch::class, 'x');
        $problems->record($deleted->id, ArchiveMismatch::class, 'y');
        $this->monitor()->check();

        $this->transitions->markArchived($copied, (string) $copied->sha256);
        $deleted->forceFill(['deleted_at' => now()])->save();

        $this->assertSame('recovered', $this->monitor()->check()['mismatch']);
        $this->assertSame([], $problems->mismatches());
        $this->assertStringStartsWith('ftdsk OK:', $this->channel->messages[1]);
    }

    public function test_a_long_list_is_cut_to_the_limit(): void
    {
        config(['ftdsk.alerts.second_copy.list_limit' => 2]);
        $problems = app(ArchiveProblems::class);

        foreach (['a', 'b', 'c', 'd'] as $name) {
            $problems->record($this->uploaded($name.'.jpg')->id, ArchiveMismatch::class, 'x');
        }

        $this->monitor()->check();

        $this->assertStringContainsString('4 photo(s)', $this->channel->messages[0]);
        $this->assertStringContainsString('+ 2 more', $this->channel->messages[0]);
    }

    public function test_messages_hold_no_photographer_data(): void
    {
        $photo = $this->uploaded('Jono-vestuves-IMG_0001.jpg');
        $waiting = $this->uploaded('Jono-krikstynos-IMG_0002.jpg');
        app(ArchiveProblems::class)->record($photo->id, ArchiveMismatch::class, 'Copy of '.$photo->original_key.' differs');
        $this->travel(3)->hours();

        $this->monitor()->check();

        $this->assertCount(2, $this->channel->messages);

        foreach ($this->channel->messages as $message) {
            foreach (['jonas', 'example.com', 'Vestuvės', 'IMG_0001', 'IMG_0002', $photo->original_key, $waiting->original_key, (string) $this->album->id] as $private) {
                $this->assertStringNotContainsString($private, $message);
            }
        }
    }

    public function test_a_second_check_while_one_is_running_does_nothing(): void
    {
        $this->uploaded('a.jpg');
        $this->travel(3)->hours();
        $lock = Cache::lock('second-copy-check', 120);
        $this->assertTrue($lock->get());

        $this->assertSame(['stale' => 'busy', 'mismatch' => 'busy'], $this->monitor()->check());
        $this->assertSame([], $this->channel->messages);

        $lock->release();

        $this->assertSame('sent', $this->monitor()->check()['stale']);
    }

    private function monitor(): SecondCopyMonitor
    {
        return app(SecondCopyMonitor::class);
    }
}
