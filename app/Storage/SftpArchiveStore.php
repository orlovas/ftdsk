<?php

namespace App\Storage;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;

/**
 * Antroji kopija SFTP serveryje: Hetzner Storage Box, vietoje – konteineris „sftp“.
 *
 * Kopija rašoma po laikinu vardu, perskaitoma ir tik sutapus SHA-256 pervadinama į galutinį raktą: po galutiniu
 * raktu niekada nėra nepatikrinto objekto. Nesutapusio failo laikinas vardas lieka (niekas netrinama, 2 invariantas)
 * ir perrašomas kitu bandymu.
 */
final class SftpArchiveStore implements ArchiveStore
{
    private const TEMPORARY_SUFFIX = '.part';

    private ?FilesystemOperator $filesystem = null;

    /**
     * @param  array{host: string, port: int, username: string, password: string|null, private_key: string|null, passphrase: string|null, host_fingerprint: string|null, root: string, timeout_seconds: int, max_tries: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function put(string $key, $source, string $sha256): void
    {
        try {
            $files = $this->filesystem();

            if ($files->fileExists($key)) {
                $actual = $this->hashOf($key);

                if ($actual !== $sha256) {
                    throw ArchiveMismatch::existing($key, $sha256, $actual);
                }

                return;
            }

            $temporary = $key.self::TEMPORARY_SUFFIX;
            $files->writeStream($temporary, $source);

            $actual = $this->hashOf($temporary);

            if ($actual !== $sha256) {
                throw ArchiveMismatch::copy($key, $sha256, $actual);
            }

            $files->move($temporary, $key);
        } catch (FilesystemException $e) {
            throw new ArchiveStoreUnavailable('Archiving '.$key.' failed: '.$e->getMessage(), previous: $e);
        }
    }

    public function read(string $key)
    {
        try {
            return $this->filesystem()->readStream($key);
        } catch (FilesystemException $e) {
            throw new ArchiveStoreUnavailable('Reading '.$key.' from the archive failed: '.$e->getMessage(), previous: $e);
        }
    }

    /**
     * SHA-256 to, kas dabar guli saugykloje (ne to, ką išsiuntėme).
     *
     * @throws FilesystemException
     */
    private function hashOf(string $path): string
    {
        $stream = $this->filesystem()->readStream($path);
        $context = hash_init('sha256');

        try {
            hash_update_stream($context, $stream);
        } finally {
            fclose($stream);
        }

        return hash_final($context);
    }

    private function filesystem(): FilesystemOperator
    {
        return $this->filesystem ??= new Filesystem(new SftpAdapter(
            new SftpConnectionProvider(
                $this->config['host'],
                $this->config['username'],
                $this->config['password'],
                $this->config['private_key'],
                $this->config['passphrase'],
                $this->config['port'],
                false,
                $this->config['timeout_seconds'],
                $this->config['max_tries'],
                $this->config['host_fingerprint'],
            ),
            $this->config['root'],
            PortableVisibilityConverter::fromArray([
                'file' => ['public' => 0640, 'private' => 0600],
                'dir' => ['public' => 0750, 'private' => 0700],
            ]),
        ));
    }
}
