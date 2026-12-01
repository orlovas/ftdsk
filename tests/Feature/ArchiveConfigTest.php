<?php

namespace Tests\Feature;

use App\Storage\ArchiveStore;
use App\Storage\SftpArchiveStore;
use InvalidArgumentException;
use Tests\TestCase;

class ArchiveConfigTest extends TestCase
{
    public function test_the_local_sftp_container_matches_the_env_example(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));
        $compose = (string) file_get_contents(base_path('compose.yaml'));

        preg_match('/^ARCHIVE_HOST=(.+)$/m', $env, $host);
        preg_match('/^ARCHIVE_PASSWORD=(.+)$/m', $env, $password);
        preg_match('/^ARCHIVE_ROOT=(.+)$/m', $env, $root);
        preg_match('/^ARCHIVE_USERNAME=(.+)$/m', $env, $username);
        preg_match('/^ARCHIVE_PORT=(.+)$/m', $env, $port);
        $dockerfile = (string) file_get_contents(base_path('docker/sftp/Dockerfile'));

        // Paslauga, kurią programa pasiekia vidiniu vardu, ir jos slaptažodis: jei išsiskiria, kopijavimas nepasiekia serverio.
        $this->assertMatchesRegularExpression('/^    '.preg_quote($host[1], '/').':\n/m', $compose);
        $this->assertStringContainsString('SFTP_PASSWORD: '.$password[1], $compose);
        // Rašomas tik katalogas „archive“ (docker/sftp/Dockerfile).
        $this->assertSame('/archive', $root[1]);
        $this->assertStringContainsString('/home/ftdsk/archive', $compose);
        // Vartotojas ir prievadas konteineryje (docker/sftp/Dockerfile) turi sutapti su .env.example.
        $this->assertStringContainsString('adduser -D -h /home/'.$username[1].' ', $dockerfile);
        $this->assertStringContainsString('EXPOSE '.$port[1], $dockerfile);
    }

    public function test_a_missing_setting_is_a_configuration_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SftpArchiveStore(['host' => '', 'username' => 'ftdsk', 'password' => 'x', 'private_key' => null, 'root' => '/archive']);
    }

    public function test_a_malformed_sha256_is_rejected_before_any_connection_is_made(): void
    {
        $store = new SftpArchiveStore(['host' => 'sftp.invalid', 'username' => 'u1', 'password' => 'x', 'private_key' => null, 'root' => '/archive']);

        $this->expectException(InvalidArgumentException::class);

        $store->put('o/x', fopen('php://memory', 'r'), 'not-a-hash');
    }

    public function test_production_refuses_to_connect_without_a_host_fingerprint(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.archive.host' => 'box.example', 'ftdsk.archive.username' => 'u1', 'ftdsk.archive.password' => 'x', 'ftdsk.archive.host_fingerprint' => null]);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(ArchiveStore::class);
    }

    public function test_the_store_is_the_sftp_one_when_a_fingerprint_is_set(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.archive.host' => 'box.example', 'ftdsk.archive.username' => 'u1', 'ftdsk.archive.password' => 'x', 'ftdsk.archive.host_fingerprint' => 'aa:bb:cc']);

        $this->assertInstanceOf(SftpArchiveStore::class, $this->app->make(ArchiveStore::class));
    }
}
