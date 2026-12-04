<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Storage\ArchiveStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeArchiveStore;
use Tests\TestCase;

/**
 * Komandos elgesys be tikrų pg_dump ir age (procesas netikras). Tikra grandinė – tests/Integration/DatabaseDumpTest.
 */
class DumpDatabaseTest extends TestCase
{
    private FakeArchiveStore $archive;

    private FakeAlertChannel $alerts;

    /** @var list<PendingProcess> */
    private array $processes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->archive = new FakeArchiveStore;
        $this->alerts = new FakeAlertChannel;
        $this->app->instance(ArchiveStore::class, $this->archive);
        $this->app->instance(AlertChannel::class, $this->alerts);

        config([
            'ftdsk.database_dump.enabled' => false,
            'ftdsk.database_dump.recipient' => 'age1example',
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.host' => 'db.example',
            'database.connections.pgsql.password' => 'very-secret',
        ]);
    }

    public function test_the_encrypted_dump_is_stored_under_a_timestamped_key(): void
    {
        $this->fakeShell('encrypted bytes');
        $this->travelTo('2026-12-04 01:30:00 UTC');

        $this->artisan('ftdsk:dump-database')
            ->expectsOutput('written: db/ftdsk-20261204T013000Z.dump.age')
            ->assertSuccessful();

        $this->assertSame(['db/ftdsk-20261204T013000Z.dump.age' => 'encrypted bytes'], $this->archive->contents);

        $process = $this->processes[0];
        $this->assertSame(['timeout', '--kill-after=10', '600', 'bash', '-o', 'pipefail', '-c'], array_slice($process->command, 0, 7));
        $this->assertStringContainsString('| age --encrypt', $process->command[7]);
        $this->assertStringNotContainsString('very-secret', implode(' ', $process->command));
        $this->assertSame('very-secret', $process->environment['PGPASSWORD']);
        $this->assertSame('db.example', $process->environment['PGHOST']);
        $this->assertSame('age1example', $process->environment['AGE_RECIPIENT']);
    }

    public function test_nothing_is_stored_when_the_dump_fails(): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'pg_dump: boom', exitCode: 1));

        $this->artisan('ftdsk:dump-database')->expectsOutput('database dump failed')->assertFailed();

        $this->assertSame([], $this->archive->contents);
        $this->assertSame([], $this->alerts->messages);
    }

    public function test_an_empty_dump_is_not_stored(): void
    {
        $this->fakeShell('');

        $this->artisan('ftdsk:dump-database')->assertFailed();

        $this->assertSame(0, $this->archive->puts);
    }

    public function test_without_a_recipient_nothing_is_run(): void
    {
        Process::fake();
        config(['ftdsk.database_dump.recipient' => null]);

        $this->artisan('ftdsk:dump-database')->assertFailed();

        Process::assertNothingRan();
    }

    public function test_a_scheduled_failure_alerts_the_operator_without_error_details(): void
    {
        $this->fakeShell('encrypted bytes');
        $this->archive->down = true;
        config(['ftdsk.database_dump.enabled' => true]);

        $this->artisan('ftdsk:dump-database')->assertFailed();

        $this->assertCount(1, $this->alerts->messages);
        $this->assertStringContainsString('database dump failed', $this->alerts->messages[0]);
        $this->assertStringNotContainsString('fake archive', $this->alerts->messages[0]);
    }

    public function test_an_unreachable_alert_channel_does_not_hide_the_failure(): void
    {
        Process::fake(fn () => Process::result(exitCode: 1));
        $this->alerts->down = true;
        config(['ftdsk.database_dump.enabled' => true]);

        $this->artisan('ftdsk:dump-database')->assertFailed();
    }

    public function test_a_broken_second_storage_setting_still_alerts(): void
    {
        Process::fake();
        $this->app->forgetInstance(ArchiveStore::class);
        config(['ftdsk.database_dump.enabled' => true, 'ftdsk.archive.host' => '']);

        $this->artisan('ftdsk:dump-database')->expectsOutput('database dump failed')->assertFailed();

        $this->assertCount(1, $this->alerts->messages);
        Process::assertNothingRan();
    }

    public function test_a_private_key_given_as_recipient_is_refused_without_being_repeated(): void
    {
        Process::fake();
        config(['ftdsk.database_dump.recipient' => 'AGE-SECRET-KEY-1EXAMPLE']);

        $this->artisan('ftdsk:dump-database')
            ->doesntExpectOutputToContain('AGE-SECRET-KEY')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_it_is_scheduled_daily_and_only_when_enabled(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:dump-database'));

        $this->assertSame('30 1 * * *', $event->expression);
        $this->assertFalse($event->filtersPass($this->app));

        config(['ftdsk.database_dump.enabled' => true]);

        $this->assertTrue($event->filtersPass($this->app));
    }

    /** Netikras apvalkalas: įrašo „iškrovą“ ten, kur ją rašytų age. */
    private function fakeShell(string $dump): void
    {
        Process::fake(function (PendingProcess $process) use ($dump) {
            $this->processes[] = $process;
            file_put_contents($process->environment['DUMP_FILE'], $dump);

            return Process::result();
        });
    }
}
