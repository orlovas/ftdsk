<?php

namespace Tests\Feature;

use App\Storage\ArchiveStore;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeArchiveStore;
use Tests\TestCase;

/**
 * Atsisakymai, kuriems nereikia PostgreSQL. Tikras atkūrimas – tests/Integration/DatabaseDumpTest.
 */
class CheckDatabaseDumpTest extends TestCase
{
    private FakeArchiveStore $archive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
        Process::fake();
        config(['database.connections.pgsql.url' => null, 'database.connections.pgsql.database' => 'ftdsk']);
    }

    public function test_without_a_key_and_without_any_dump_it_says_so(): void
    {
        $this->artisan('ftdsk:check-database-dump', ['--identity' => __FILE__, '--into' => 'check'])
            ->expectsOutput('there is no dump in the second storage')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_without_a_key_the_newest_dump_in_the_second_storage_is_taken(): void
    {
        $this->archive->place('db/ftdsk-20261203T013000Z.dump.age', 'old');
        $this->archive->place('db/ftdsk-20261204T013000Z.dump.age', 'new');
        $this->archive->place('db/notes.txt', 'not a dump');

        // Atsisakoma dėl paskirties bazės, bet jau pasirinkus iškrovą: PostgreSQL šiam testui nereikia.
        $this->artisan('ftdsk:check-database-dump', ['--identity' => __FILE__, '--into' => 'ftdsk'])
            ->expectsOutput('dump: db/ftdsk-20261204T013000Z.dump.age')
            ->assertFailed();
    }

    public function test_the_application_database_is_never_a_target(): void
    {
        $this->artisan('ftdsk:check-database-dump', ['key' => 'db/x', '--identity' => __FILE__, '--into' => 'ftdsk'])
            ->expectsOutput('Refusing to restore into the application database.')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_an_unreadable_identity_file_stops_before_anything_is_run(): void
    {
        $this->artisan('ftdsk:check-database-dump', ['key' => 'db/x', '--identity' => '/no/such/key', '--into' => 'check'])
            ->expectsOutput('Cannot read the identity file /no/such/key.')
            ->assertFailed();

        Process::assertNothingRan();
    }
}
