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

        // Paslauga, kurią programa pasiekia vidiniu vardu, ir jos slaptažodis: jei išsiskiria, kopijavimas nepasiekia serverio.
        $this->assertMatchesRegularExpression('/^    '.preg_quote($host[1], '/').':\n/m', $compose);
        $this->assertStringContainsString('SFTP_PASSWORD: '.$password[1], $compose);
        // Rašomas tik katalogas „archive“ (docker/sftp/Dockerfile).
        $this->assertSame('/archive', $root[1]);
        $this->assertStringContainsString('/home/ftdsk/archive', $compose);
    }

    public function test_production_refuses_to_connect_without_a_host_fingerprint(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.archive.host_fingerprint' => null]);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(ArchiveStore::class);
    }

    public function test_the_store_is_the_sftp_one_when_a_fingerprint_is_set(): void
    {
        $this->app['env'] = 'production';
        config(['ftdsk.archive.host_fingerprint' => 'aa:bb:cc']);

        $this->assertInstanceOf(SftpArchiveStore::class, $this->app->make(ArchiveStore::class));
    }
}
