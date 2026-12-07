<?php

namespace Tests\Integration;

use App\Services\DatabaseDump;
use App\Storage\ArchiveStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

/**
 * Visa grandinė su tikrais įrankiais: pg_dump → age → konteineris „sftp“ → age → pg_restore, konteineris „postgres“.
 * Paleidžiama ten, kur jie yra: „make test“ ir CI darbe „stack“. Duomenys sugeneruoti, bazės – laikinos.
 */
class DatabaseDumpTest extends TestCase
{
    private string $source;

    private string $target;

    private string $identity;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower((string) Str::ulid());
        $this->source = 'dump_source_'.$suffix;
        $this->target = 'dump_target_'.$suffix;
        $this->identity = sys_get_temp_dir().'/age-'.$suffix;

        $this->pdo('postgres')->exec('CREATE DATABASE '.$this->source);
        $this->pdo('postgres')->exec('CREATE DATABASE '.$this->target);

        $this->pdo($this->source)->exec(
            'CREATE TABLE accounts (id int); INSERT INTO accounts VALUES (1), (2);
             CREATE TABLE albums (id int); INSERT INTO albums VALUES (1);
             CREATE TABLE photos (id int); INSERT INTO photos VALUES (1), (2), (3);'
        );

        Process::run(['age-keygen', '-o', $this->identity])->throw();

        config([
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.database' => $this->source,
            'ftdsk.database_dump.recipient' => trim(Process::run(['age-keygen', '-y', $this->identity])->throw()->output()),
            'ftdsk.database_dump.directory' => 'db/test/'.$suffix,
            'ftdsk.database_dump.env_directory' => 'env/test/'.$suffix,
        ]);
    }

    protected function tearDown(): void
    {
        $this->pdo('postgres')->exec('DROP DATABASE IF EXISTS '.$this->source.' WITH (FORCE)');
        $this->pdo('postgres')->exec('DROP DATABASE IF EXISTS '.$this->target.' WITH (FORCE)');

        if (is_file($this->identity)) {
            unlink($this->identity);
        }

        parent::tearDown();
    }

    public function test_the_newest_dump_restores_into_an_empty_database(): void
    {
        $this->assertSame(0, Artisan::call('ftdsk:dump-database'), Artisan::output());

        $exit = Artisan::call('ftdsk:check-database-dump', ['--identity' => $this->identity, '--into' => $this->target]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('accounts: 2', $output);
        $this->assertStringContainsString('albums: 1', $output);
        $this->assertStringContainsString('photos: 3', $output);

        // Antrą kartą į tą pačią bazę – ne: ji nebetuščia.
        $this->assertSame(1, Artisan::call('ftdsk:check-database-dump', ['--identity' => $this->identity, '--into' => $this->target]));
        $this->assertStringContainsString('is not empty', Artisan::output());
    }

    public function test_the_environment_copy_opens_with_the_private_key_and_only_ciphertext_is_stored(): void
    {
        $contents = "APP_KEY=base64:test-only\nDB_PASSWORD=not-a-real-one\n";

        $written = app(DatabaseDump::class)->backupEnvironment($contents);

        $stored = (string) stream_get_contents(app(ArchiveStore::class)->read($written['key']));
        $this->assertStringNotContainsString('not-a-real-one', $stored);

        $file = sys_get_temp_dir().'/env-'.Str::ulid().'.age';
        file_put_contents($file, $stored);
        $decrypted = Process::run(['age', '--decrypt', '--identity', $this->identity, $file])->throw()->output();
        unlink($file);

        $this->assertSame($contents, $decrypted);
    }

    public function test_another_key_cannot_open_the_dump(): void
    {
        $this->assertSame(0, Artisan::call('ftdsk:dump-database'), Artisan::output());

        unlink($this->identity);
        Process::run(['age-keygen', '-o', $this->identity])->throw();

        $this->assertSame(1, Artisan::call('ftdsk:check-database-dump', ['--identity' => $this->identity, '--into' => $this->target]));
        $this->assertStringContainsString('the check FAILED', Artisan::output());
        $this->assertSame(0, (int) $this->pdo($this->target)
            ->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'")->fetchColumn());
    }

    public function test_a_database_with_objects_in_another_schema_is_not_empty(): void
    {
        $this->assertSame(0, Artisan::call('ftdsk:dump-database'), Artisan::output());
        $this->pdo($this->target)->exec('CREATE SCHEMA other; CREATE TABLE other.kept (id int)');

        $this->assertSame(1, Artisan::call('ftdsk:check-database-dump', ['--identity' => $this->identity, '--into' => $this->target]));
        $this->assertStringContainsString('is not empty', Artisan::output());
    }

    private function pdo(string $database): PDO
    {
        $config = config('database.connections.pgsql');

        return new PDO(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $database),
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
}
