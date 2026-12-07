<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Jobs\BuildZipPart;
use App\Models\ZipPart;
use App\Storage\OriginalStoreUnavailable;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ComposeFiles;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use UnexpectedValueException;

/**
 * B-02, PR 5 (5c): ZIP dalies sudarymo užduotis, jos eilė, darbuotojas ir tvarkaraštis.
 */
class BuildZipPartTest extends TestCase
{
    use ComposeFiles;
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

    public function test_the_job_takes_its_connection_and_limits_from_the_configuration(): void
    {
        $job = new BuildZipPart('part');

        $this->assertSame(
            ['zip', 3, [60, 300], 7200, 86400, true],
            [$job->connection, $job->tries, $job->backoff(), $job->timeout, $job->uniqueFor, $job->failOnTimeout],
        );
    }

    public function test_the_zip_queue_waits_longer_than_the_job_may_run(): void
    {
        $connection = config('queue.connections.'.BuildZipPart::CONNECTION);
        $retryAfter = (int) $connection['retry_after'];

        // Kitaip eilė tą pačią dalį atiduotų antrą kartą, kol pirmasis bandymas dar siunčia.
        $this->assertGreaterThan((int) config('ftdsk.zip.build.timeout_seconds'), $retryAfter);
        $this->assertGreaterThan((int) config('ftdsk.zip.build.tries') * $retryAfter, (int) config('ftdsk.zip.build.unique_for_seconds'));
        // Savas eilės pavadinimas: nuotraukų darbuotojai ZIP užduočių nepaima.
        $this->assertNotContains($connection['queue'], [config('ftdsk.processing.queue'), config('ftdsk.login.mail_queue')]);
    }

    #[DataProvider('composeFiles')]
    public function test_exactly_one_worker_builds_zip_parts(string $file): void
    {
        // Du darbuotojai vienu metu siųstų dvi iki 3,5 GiB dalis.
        $compose = (string) file_get_contents(base_path($file));

        $this->assertSame(1, preg_match_all('/^\s+command:.*\'queue:work\', \''.BuildZipPart::CONNECTION.'\'/m', $compose));
        $this->assertMatchesRegularExpression('/^    zip-worker:\n(?:        .*\n|\n)*?        deploy:\n            replicas: 1\n/m', $compose);
    }

    public function test_the_reconcile_command_is_scheduled_every_five_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:reconcile-zips'));

        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_the_command_queues_one_job_per_part_and_no_second_one_while_it_is_alive(): void
    {
        $part = $this->waitingPart();

        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();
        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();

        Queue::assertPushed(BuildZipPart::class, 1);
        Queue::assertPushed(BuildZipPart::class, fn (BuildZipPart $job) => $job->partId === $part->id);
    }

    public function test_the_job_builds_the_part(): void
    {
        $part = $this->waitingPart();

        $this->runJob($part);

        $this->assertSame(ZipPartState::Ready, $part->refresh()->state);
        $this->assertSame($part->bytes, $this->originals->size($part->key));
    }

    public function test_the_job_leaves_the_part_for_later_while_the_album_is_not_settled(): void
    {
        $part = $this->waitingPart();
        $this->accepted('b.jpg', random_bytes(1000));

        $this->runJob($part);

        $this->assertSame(ZipPartState::Building, $part->refresh()->state);
        $this->assertNull($this->originals->size($part->key));
    }

    public function test_a_retry_goes_on_although_the_album_is_not_settled_any_more(): void
    {
        $part = $this->waitingPart();
        $this->accepted('b.jpg', random_bytes(1000));
        $queued = Mockery::mock(Job::class);
        $queued->shouldReceive('attempts')->andReturn(2);

        (new BuildZipPart($part->id))->setJob($queued)->handle(app(ZipPartBuilder::class));

        $this->assertSame(ZipPartState::Ready, $part->refresh()->state);
    }

    public function test_a_second_queued_job_does_nothing_during_the_pause(): void
    {
        $part = $this->waitingPart();
        (new BuildZipPart($part->id))->failed(new RuntimeException('Broken pipe'));

        $this->runJob($part);

        $this->assertNull($this->originals->size($part->key));
    }

    public function test_any_other_error_fails_the_attempt_too(): void
    {
        $part = $this->waitingPart();
        $part->forceFill(['key' => 'z/kitas.zip'])->save();

        $this->expectException(UnexpectedValueException::class);
        $this->runJob($part);
    }

    public function test_an_unavailable_store_fails_the_attempt_so_that_the_queue_retries_it(): void
    {
        $part = $this->waitingPart();
        $this->originals->down = true;

        $this->expectException(OriginalStoreUnavailable::class);
        $this->runJob($part);
    }

    public function test_after_the_last_attempt_the_part_is_not_queued_again_for_a_while(): void
    {
        $part = $this->waitingPart();
        Log::spy();

        (new BuildZipPart($part->id))->failed(new RuntimeException('Broken pipe'));
        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();

        Log::shouldHaveReceived('error')->once();
        Queue::assertNotPushed(BuildZipPart::class);
        $this->assertSame(ZipPartState::Building, $part->refresh()->state);

        $this->travel((int) config('ftdsk.zip.build.pause_after_failure_seconds') + 1)->seconds();
        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();

        Queue::assertPushed(BuildZipPart::class, 1);
    }

    private function waitingPart(): ZipPart
    {
        $this->uploaded('a.jpg');
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();

        return app(ZipReconciler::class)->reconcile($this->album)->sole();
    }

    private function runJob(ZipPart $part): void
    {
        (new BuildZipPart($part->id))->handle(app(ZipPartBuilder::class));
    }
}
