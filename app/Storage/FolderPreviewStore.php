<?php

namespace App\Storage;

/**
 * Peržiūros aplanke: vietinei aplinkai ir testams (Bunny vietoje). Tas pats raktų išdėstymas kaip Bunny zonoje.
 */
final class FolderPreviewStore implements PreviewStore
{
    public function __construct(private readonly string $root) {}

    public function put(string $key, string $contents, string $contentType): void
    {
        $path = rtrim($this->root, '/').'/'.$key;
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new PreviewStoreUnavailable('Cannot create '.$directory);
        }

        // Per laikiną failą, kad skaitytojas niekada nepamatytų pusiau įrašyto varianto.
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.part';

        if (file_put_contents($temporary, $contents) === false || ! rename($temporary, $path)) {
            throw new PreviewStoreUnavailable('Cannot write '.$path);
        }
    }
}
