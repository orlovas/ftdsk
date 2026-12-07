<?php

namespace Tests\Feature;

use App\Storage\ArchiveStore;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeArchiveStore;
use Tests\TestCase;

/**
 * Serverio .env kopija (D-051) be tikro age: procesas netikras. Tikra grandinė (age) – tests/Integration/DatabaseDumpTest.
 */
class BackupEnvTest extends TestCase
{
    private FakeArchiveStore $archive;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
        config(['ftdsk.database_dump.recipient' => 'age1example']);
        $this->file = (string) tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($this->file, "APP_KEY=base64:secret-value\nDB_PASSWORD=very-secret\n");
    }

    protected function tearDown(): void
    {
        unlink($this->file);

        parent::tearDown();
    }

    public function test_the_contents_go_only_to_age_stdin_and_the_result_under_env(): void
    {
        $seen = [];
        Process::fake(function (PendingProcess $process) use (&$seen) {
            $seen[] = $process;
            file_put_contents($process->environment['DUMP_FILE'], 'encrypted env');

            return Process::result();
        });
        $this->travelTo('2026-12-07 10:00:00 UTC');

        $this->artisan('ftdsk:backup-env', ['file' => $this->file])
            ->expectsOutput('written: env/ftdsk-20261207T100000Z.env.age')
            ->assertSuccessful();

        $this->assertSame(['env/ftdsk-20261207T100000Z.env.age' => 'encrypted env'], $this->archive->contents);
        $this->assertSame("APP_KEY=base64:secret-value\nDB_PASSWORD=very-secret\n", $seen[0]->input);
        $this->assertStringStartsWith('age --encrypt', $seen[0]->command[7]);
        $this->assertStringNotContainsString('very-secret', implode(' ', $seen[0]->command));
        $this->assertSame('age1example', $seen[0]->environment['AGE_RECIPIENT']);
    }

    public function test_an_empty_file_or_a_missing_recipient_stores_nothing(): void
    {
        Process::fake();

        file_put_contents($this->file, "\n");
        $this->artisan('ftdsk:backup-env', ['file' => $this->file])->assertFailed();

        file_put_contents($this->file, "APP_KEY=x\n");
        config(['ftdsk.database_dump.recipient' => null]);
        $this->artisan('ftdsk:backup-env', ['file' => $this->file])->assertFailed();

        $this->artisan('ftdsk:backup-env', ['file' => $this->file.'-missing'])->assertFailed();

        Process::assertNothingRan();
        $this->assertSame([], $this->archive->contents);
    }
}
