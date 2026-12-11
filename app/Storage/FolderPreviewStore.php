<?php

namespace App\Storage;

use App\Models\Photo;

/**
 * Peržiūros aplanke: vietinei aplinkai ir testams (Bunny vietoje). Tas pats raktų išdėstymas kaip Bunny zonoje.
 */
final class FolderPreviewStore implements PreviewStore
{
    public function __construct(private readonly string $root) {}

    public function url(string $key): string
    {
        return url('_previews/'.$key);
    }

    /**
     * Failo kelias diske arba null, jei rakto nėra ar jis išeina už aplanko ribų. Tik vietinei aplinkai:
     * jį naudoja LocalPreviewController, kad paprasta „artisan serve“ aplinka turėtų ką rodyti vietoje Bunny.
     */
    public function pathOf(string $key): ?string
    {
        // Nulinis baitas realpath() sukeltų išimtį (500) vietoj 404.
        if (str_contains($key, "\0")) {
            return null;
        }

        $root = realpath($this->root);
        $path = realpath(rtrim($this->root, '/').'/'.$key);

        if ($root === false || $path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            return null;
        }

        return $path;
    }

    public function read(string $key): string
    {
        $path = $this->pathOf($key);
        $contents = $path === null ? false : file_get_contents($path);

        if ($contents === false) {
            throw new PreviewStoreUnavailable('Cannot read '.$key);
        }

        return $contents;
    }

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

    public function erasePhoto(string $albumId, string $photoId): void
    {
        $directory = rtrim($this->root, '/').'/'.Photo::previewFolder($albumId, $photoId);

        if (! is_dir($directory)) {
            return;
        }

        // Ir nebaigti „*.part“: aplanke tik šios nuotraukos failai.
        foreach (glob($directory.'*') ?: [] as $path) {
            if (! unlink($path)) {
                throw new PreviewStoreUnavailable('Cannot erase '.$path);
            }
        }

        if (! rmdir($directory)) {
            throw new PreviewStoreUnavailable('Cannot erase '.$directory);
        }
    }
}
