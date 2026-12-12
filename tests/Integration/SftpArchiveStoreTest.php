<?php

namespace Tests\Integration;

use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\SftpArchiveStore;
use Illuminate\Support\Str;
use League\Flysystem\Filesystem;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Tikras SFTP serveris – konteineris „sftp“ iš compose.yaml.
 * Paleidžiama ten, kur jis yra: „make test“ ir CI darbe „stack“.
 */
class SftpArchiveStoreTest extends TestCase
{
    private SftpArchiveStore $store;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new SftpArchiveStore(config('ftdsk.archive'));

        // Atskiras katalogas kiekvienam testui, kad objektai nesimaišytų.
        $this->prefix = 'o/test/'.Str::ulid();
    }

    public function test_a_copy_is_stored_under_the_final_key_and_read_back_byte_for_byte(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(1_500_000);

        $this->store->put($key, $this->stream($body), hash('sha256', $body));

        $this->assertSame($body, stream_get_contents($this->store->read($key)));
    }

    public function test_a_copy_with_a_wrong_sha256_never_appears_under_the_final_key(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(300_000);

        try {
            // Duomenų bazėje kita suma: tarsi kopija būtų pakeista ar sugadinta.
            $this->store->put($key, $this->stream($body), hash('sha256', $body.'x'));
            $this->fail('A mismatch must be reported.');
        } catch (ArchiveMismatch $e) {
            $this->assertFalse($e->existing);
        }

        $this->assertFalse($this->store->exists($key));
    }

    public function test_a_copy_can_be_put_again_after_a_failed_attempt(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(200_000);

        try {
            $this->store->put($key, $this->stream($body), hash('sha256', $body.'x'));
        } catch (ArchiveMismatch) {
            // Nesėkmingas bandymas paliko tik laikiną failą, galutinis raktas laisvas.
        }

        $this->store->put($key, $this->stream($body), hash('sha256', $body));

        $this->assertTrue($this->store->exists($key));
        $this->assertSame($body, stream_get_contents($this->store->read($key)));
    }

    public function test_the_same_copy_put_twice_is_accepted_and_stays_the_same(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(200_000);

        $this->store->put($key, $this->stream($body), hash('sha256', $body));
        $this->store->put($key, $this->stream($body), hash('sha256', $body));

        $this->assertSame($body, stream_get_contents($this->store->read($key)));
    }

    public function test_erasing_removes_the_copy_and_its_partial_files_only(): void
    {
        $key = $this->prefix.'/photo';
        $other = $this->prefix.'/photo2';
        $body = random_bytes(100_000);
        $this->store->put($key, $this->stream($body), hash('sha256', $body));
        $this->store->put($other, $this->stream($body), hash('sha256', $body));
        // Kaip po nutrūkusio kopijavimo: „{raktas}.{ulid}.part“.
        $this->store->put($key.'.01JZZZZZZZZZZZZZZZZZZZZZZZ.part', $this->stream($body), hash('sha256', $body));

        $this->store->erase($key);

        $this->assertFalse($this->store->exists($key));
        $this->assertTrue($this->store->exists($other));
        $this->assertSame([], array_filter($this->store->partialFiles(), fn (array $file) => str_starts_with($file['path'], $this->prefix.'/')));
        $this->store->erase($key);
    }

    public function test_reading_a_missing_copy_is_reported_as_unavailable(): void
    {
        $this->assertFalse($this->store->exists($this->prefix.'/missing'));

        $this->expectException(ArchiveStoreUnavailable::class);
        $this->store->read($this->prefix.'/missing');
    }

    public function test_an_existing_object_is_never_overwritten_by_different_content(): void
    {
        $key = $this->prefix.'/photo';
        $first = random_bytes(200_000);
        $second = random_bytes(200_000);

        $this->store->put($key, $this->stream($first), hash('sha256', $first));

        try {
            $this->store->put($key, $this->stream($second), hash('sha256', $second));
            $this->fail('A different object under an existing key must be reported.');
        } catch (ArchiveMismatch $e) {
            $this->assertTrue($e->existing);
        }

        $this->assertSame($first, stream_get_contents($this->store->read($key)));
    }

    public function test_an_unreachable_server_is_unavailable_not_a_mismatch(): void
    {
        $store = new SftpArchiveStore(['host' => 'sftp.invalid', 'timeout_seconds' => 2, 'max_tries' => 1] + config('ftdsk.archive'));

        $this->expectException(ArchiveStoreUnavailable::class);
        $store->put($this->prefix.'/photo', $this->stream('x'), hash('sha256', 'x'));
    }

    public function test_a_source_that_is_not_at_its_start_is_still_stored_whole(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(300_000);
        $source = $this->stream($body);

        // Kaip po OriginalCopy: failas ką tik užrašytas, rodyklė jo gale arba vidury.
        fread($source, 100_000);

        $this->store->put($key, $source, hash('sha256', $body));

        $this->assertSame($body, stream_get_contents($this->store->read($key)));
    }

    public function test_a_failed_attempt_leaves_exactly_one_part_file_and_nothing_under_the_final_key(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(200_000);

        try {
            $this->store->put($key, $this->stream($body), hash('sha256', $body.'x'));
            $this->fail('A mismatch must be reported.');
        } catch (ArchiveMismatch) {
            // Laukiama: čia tikrinama, kas liko saugykloje.
        }

        $files = $this->filesIn($this->prefix);

        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('#^photo\.[0-9A-Za-z]{26}\.part$#', $files[0]);
    }

    public function test_renaming_never_replaces_an_existing_object(): void
    {
        $existing = $this->prefix.'/existing';
        $other = $this->prefix.'/other';
        $first = random_bytes(100_000);
        $second = random_bytes(100_000);
        $this->store->put($existing, $this->stream($first), hash('sha256', $first));
        $this->store->put($other, $this->stream($second), hash('sha256', $second));

        // Žemo lygio pervadinimas privatus: tikrinama pati SFTP operacija, kurios Filesystem::move() nenaudoja.
        $rename = new ReflectionMethod($this->store, 'rename');

        try {
            $rename->invoke($this->store, $other, $existing);
            $this->fail('Renaming onto an existing object must fail.');
        } catch (ArchiveStoreUnavailable) {
            // Laukiama.
        }

        $this->assertSame($first, stream_get_contents($this->store->read($existing)));
        $this->assertSame($second, stream_get_contents($this->store->read($other)));
    }

    public function test_partial_files_are_listed_with_their_size_and_stay_where_they_are(): void
    {
        $key = $this->prefix.'/photo';
        $body = random_bytes(200_000);

        try {
            $this->store->put($key, $this->stream($body), hash('sha256', $body.'x'));
            $this->fail('A mismatch must be reported.');
        } catch (ArchiveMismatch) {
            // Laukiama: lieka vienas *.part failas.
        }

        $this->store->put($this->prefix.'/whole', $this->stream($body), hash('sha256', $body));

        $mine = fn (): array => array_values(array_filter(
            $this->store->partialFiles(),
            fn (array $file): bool => str_starts_with($file['path'], $this->prefix.'/'),
        ));
        $found = $mine();

        $this->assertCount(1, $found);
        $this->assertStringStartsWith($key.'.', $found[0]['path']);
        $this->assertSame(200_000, $found[0]['bytes']);
        $this->assertNotNull($found[0]['modified']);
        // Sąrašas nieko nepašalino.
        $this->assertSame($found, $mine());
    }

    public function test_partial_files_of_one_directory_can_be_listed_and_erased_by_their_own_path(): void
    {
        try {
            $this->store->put($this->prefix.'/photo', $this->stream('x'), hash('sha256', 'y'));
            $this->fail('A mismatch must be reported.');
        } catch (ArchiveMismatch) {
            // Laukiama: lieka vienas *.part failas.
        }

        $found = $this->store->partialFiles($this->prefix);

        $this->assertCount(1, $found);
        $this->assertStringStartsWith($this->prefix.'/photo.', $found[0]['path']);
        $this->assertSame([], $this->store->partialFiles($this->prefix.'/nera'));

        $this->store->erase($found[0]['path']);

        $this->assertSame([], $this->store->partialFiles($this->prefix));
    }

    public function test_a_missing_root_directory_is_an_error_not_an_empty_list(): void
    {
        $store = new SftpArchiveStore(['root' => '/archive/nera-'.Str::ulid()] + config('ftdsk.archive'));

        $this->expectException(ArchiveStoreUnavailable::class);
        $store->partialFiles();
    }

    public function test_a_directory_that_cannot_be_read_is_an_error_not_a_shorter_list(): void
    {
        $this->store->put($this->prefix.'/photo', $this->stream('x'), hash('sha256', 'x'));
        $provider = $this->connectionProvider();
        $connection = $provider->provideConnection();
        $directory = rtrim((string) config('ftdsk.archive.root'), '/').'/'.$this->prefix;
        $this->assertNotFalse($connection->chmod(0000, $directory));

        try {
            $this->store->partialFiles();
            $this->fail('An unreadable directory must be reported.');
        } catch (ArchiveStoreUnavailable) {
            // Laukiama.
        } finally {
            // Kitaip kiti testai nebegalėtų išvardyti saugyklos.
            $connection->chmod(0755, $directory);
        }
    }

    private function connectionProvider(): SftpConnectionProvider
    {
        /** @var array<string, mixed> $config */
        $config = config('ftdsk.archive');

        return new SftpConnectionProvider(
            $config['host'],
            $config['username'],
            $config['password'],
            $config['private_key'],
            $config['passphrase'],
            $config['port'],
            false,
            $config['timeout_seconds'],
            $config['max_tries'],
            $config['host_fingerprint'],
        );
    }

    /**
     * Visų failų vardai kataloge (ne tik *.part), žiūrint pro atskirą ryšį.
     *
     * @return list<string>
     */
    private function filesIn(string $directory): array
    {
        $filesystem = new Filesystem(new SftpAdapter($this->connectionProvider(), (string) config('ftdsk.archive.root')));

        $names = [];

        foreach ($filesystem->listContents($directory) as $item) {
            $names[] = basename($item->path());
        }

        sort($names);

        return $names;
    }

    /**
     * @return resource
     */
    private function stream(string $body)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $body);
        rewind($stream);

        return $stream;
    }
}
