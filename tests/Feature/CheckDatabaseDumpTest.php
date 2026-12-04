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
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ArchiveStore::class, new FakeArchiveStore);
        Process::fake();
        config(['database.connections.pgsql.url' => null, 'database.connections.pgsql.database' => 'ftdsk']);
    }

    public function test_without_a_key_and_with_no_remembered_dump_it_asks_for_one(): void
    {
        $this->artisan('ftdsk:check-database-dump', ['--identity' => __FILE__, '--into' => 'check'])
            ->expectsOutput('no dump is remembered here, pass its key')
            ->assertFailed();

        Process::assertNothingRan();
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
