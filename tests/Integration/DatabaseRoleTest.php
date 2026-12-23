<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * ftdsk:database-role su tikru PostgreSQL (konteineris „postgres“): laikina bazė su visomis migracijomis ir laikina
 * rolė. Savininkas – testų prisijungimo vartotojas.
 */
class DatabaseRoleTest extends TestCase
{
    private string $database;

    private string $role;

    /** @var array<string, mixed> */
    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower((string) Str::ulid());
        $this->database = 'role_db_'.$suffix;
        $this->role = 'role_app_'.$suffix;
        $this->owner = config('database.connections.pgsql');

        $this->connect('postgres', $this->owner['username'], $this->owner['password'])->exec('CREATE DATABASE '.$this->database);
        $this->useConnection($this->owner['username'], $this->owner['password']);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
    }

    protected function tearDown(): void
    {
        DB::purge('pgsql');
        $server = $this->connect('postgres', $this->owner['username'], $this->owner['password']);
        $server->exec('DROP DATABASE IF EXISTS '.$this->database.' WITH (FORCE)');
        $server->exec('DROP ROLE IF EXISTS '.$this->role);

        parent::tearDown();
    }

    public function test_the_application_role_reads_and_writes_data_but_cannot_change_the_schema(): void
    {
        $this->setUpRole('first-password');
        // Antrą kartą – tas pats rezultatas be klaidų.
        $this->setUpRole('first-password');

        $app = $this->connect($this->database, $this->role, 'first-password');
        $flags = $app->query('SELECT rolsuper, rolcreaterole, rolcreatedb, rolreplication, rolbypassrls FROM pg_roles WHERE rolname = current_user')->fetch(PDO::FETCH_NUM);
        $this->assertSame([false, false, false, false, false], $flags);

        // Įrašas su sekos numeriu, keitimas ir trynimas.
        $app->exec("INSERT INTO jobs (queue, payload, attempts, available_at, created_at) VALUES ('q', '{}', 0, 0, 0)");
        $this->assertSame(1, $app->exec('UPDATE jobs SET attempts = 1'));
        $this->assertSame(1, $app->exec('DELETE FROM jobs'));
        $this->assertSame(0, $app->exec('DELETE FROM accounts'));

        foreach ([
            'CREATE TABLE extra (id int)',
            'DROP TABLE jobs',
            'ALTER TABLE accounts ADD COLUMN extra int',
            'TRUNCATE jobs',
            'CREATE ROLE '.$this->role.'_more',
            'CREATE DATABASE '.$this->database.'_more',
            "INSERT INTO migrations (migration, batch) VALUES ('x', 1)",
            'DELETE FROM migrations',
        ] as $statement) {
            $this->assertDenied($app, $statement);
        }
    }

    public function test_tables_created_by_a_later_migration_are_usable(): void
    {
        $this->setUpRole('first-password');
        $this->connect($this->database, $this->owner['username'], $this->owner['password'])
            ->exec('CREATE TABLE later (id serial PRIMARY KEY)');

        $app = $this->connect($this->database, $this->role, 'first-password');

        $this->assertSame(1, $app->exec('INSERT INTO later DEFAULT VALUES'));
    }

    public function test_a_new_password_replaces_the_old_one(): void
    {
        $this->setUpRole('first-password');
        $this->setUpRole("second'password");

        $this->connect($this->database, $this->role, "second'password");

        $this->expectException(PDOException::class);
        $this->connect($this->database, $this->role, 'first-password');
    }

    /**
     * Atsukus išleidimą senas kodas migracijas ir iškrovą leidžia programos role.
     */
    public function test_the_role_can_run_migrate_with_nothing_pending_and_dump_the_database(): void
    {
        $this->setUpRole('first-password');
        $this->useConnection($this->role, 'first-password');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

        $dump = Process::env([
            'PGHOST' => (string) $this->owner['host'],
            'PGPORT' => (string) $this->owner['port'],
            'PGDATABASE' => $this->database,
            'PGUSER' => $this->role,
            'PGPASSWORD' => 'first-password',
        ])->run(['pg_dump', '--format=custom']);

        $this->assertTrue($dump->successful(), $dump->errorOutput());
    }

    public function test_a_failure_does_not_print_the_password(): void
    {
        // Vardą „pg_…“ PostgreSQL rezervuoja: sakinys nepavyksta.
        config(['ftdsk.database_role.username' => 'pg_reserved', 'ftdsk.database_role.password' => 'not-to-be-shown']);

        $this->assertSame(1, Artisan::call('ftdsk:database-role'));
        $output = Artisan::output();

        $this->assertStringContainsString('SQLSTATE', $output);
        $this->assertStringNotContainsString('not-to-be-shown', $output);
    }

    private function setUpRole(string $password): void
    {
        config(['ftdsk.database_role.username' => $this->role, 'ftdsk.database_role.password' => $password]);

        $this->assertSame(0, Artisan::call('ftdsk:database-role'), Artisan::output());
    }

    private function useConnection(string $username, string $password): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.database' => $this->database,
            'database.connections.pgsql.username' => $username,
            'database.connections.pgsql.password' => $password,
        ]);
        DB::purge('pgsql');
    }

    private function assertDenied(PDO $app, string $statement): void
    {
        try {
            $app->exec($statement);
        } catch (PDOException $exception) {
            $this->assertSame('42501', $exception->getCode(), $statement);

            return;
        }

        $this->fail('Allowed: '.$statement);
    }

    private function connect(string $database, string $username, string $password): PDO
    {
        return new PDO(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', $this->owner['host'], $this->owner['port'], $database),
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
}
