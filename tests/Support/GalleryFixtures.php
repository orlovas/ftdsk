<?php

namespace Tests\Support;

use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Preview;
use App\Processing\ProcessingResult;
use App\Processing\StoredPreview;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Storage\PreviewStore;
use App\Uploads\DeclaredFile;
use Illuminate\Support\Facades\File;

/**
 * Paskelbta fotografo „jonas“ galerija su peržiūromis tikrame aplanke (ne Bunny): bendra GalleryTest ir
 * GalleryAccessTest. Naudojanti klasė iškviečia setUpGallery() ir tearDownGallery().
 */
trait GalleryFixtures
{
    private string $root;

    private string $ownerDevice;

    private Account $account;

    private Album $album;

    private PhotoTransitions $transitions;

    protected function setUpGallery(): void
    {
        $this->root = sys_get_temp_dir().'/ftdsk-gallery-'.bin2hex(random_bytes(4));
        config(['ftdsk.previews.driver' => 'folder', 'ftdsk.previews.folder.path' => $this->root]);

        $this->ownerDevice = $this->signIn();
        $this->account = $this->accountOf($this->ownerDevice);
        $this->account->slug = 'jonas';
        $this->account->email = 'jonas@example.com';
        $this->account->save();

        $this->transitions = app(PhotoTransitions::class);
        $this->album = $this->publishedAlbum('Vestuvės');
    }

    protected function tearDownGallery(): void
    {
        File::deleteDirectory($this->root);
    }

    protected function publishedAlbum(string $title): Album
    {
        $album = app(AlbumCreator::class)->createDraft($this->account, $title);
        $album->forceFill(['published_at' => now()])->save();

        return $album;
    }

    protected function urlOf(Album $album): string
    {
        return route('gallery.show', ['photographer' => 'jonas', 'gallery' => $album->slug]);
    }

    protected function photoUrlOf(Photo $photo): string
    {
        return route('gallery.photo', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);
    }

    protected function downloadUrlOf(Photo $photo): string
    {
        return route('gallery.photo.download', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);
    }

    protected function keyOf(Photo $photo, string $variant): string
    {
        return $photo->previews->firstWhere('variant', $variant)->key;
    }

    /** Su $body saugykloje atsiranda tikras turinys, ir processed() įrašo jo kontrolines sumas. */
    protected function accepted(string $name, ?string $body = null): Photo
    {
        $bytes = $body === null ? 1000 : strlen($body);
        $photo = $this->transitions->startUpload($this->album, new DeclaredFile($name, $bytes), now()->addHour());

        if ($body === null) {
            $this->originals->put($photo->original_key, $bytes);
        } else {
            $this->originals->putContents($photo->original_key, $body);
        }

        return $this->transitions->verifyUpload($photo);
    }

    /** Apdorota nuotrauka su tikru turiniu saugykloje: jos reikia ZIP dalims. */
    protected function uploaded(string $name, int $bytes = 1000): Photo
    {
        return $this->processed($this->accepted($name, random_bytes($bytes)));
    }

    protected function withPreviews(Photo $photo, int $width = 6000, int $height = 4000): Photo
    {
        // Eilutės be PhotoTransitions: čia sąmoningai gaunama būsena, kurios tikra eiga neduotų.
        $photo->forceFill(['width' => $width, 'height' => $height, 'avg_color' => '#807a4e'])->save();

        foreach (['thumb' => 'webp', 'view' => 'jpg'] as $variant => $extension) {
            $preview = new Preview;
            $preview->photo_id = $photo->id;
            $preview->variant = $variant;
            $preview->key = Photo::previewKey($this->album->id, $photo->id, $variant, substr(md5($photo->id), 0, 16), $extension);
            $preview->bytes = 12;
            $preview->save();
        }

        return $photo->load('previews');
    }

    protected function ready(string $name, int $width = 6000, int $height = 4000, string $color = '#807a4e'): Photo
    {
        return $this->processed($this->accepted($name), $width, $height, $color);
    }

    protected function processed(Photo $photo, int $width = 6000, int $height = 4000, string $color = '#807a4e'): Photo
    {
        $store = app(PreviewStore::class);
        $hash = substr(md5($photo->id), 0, 16);
        $stored = [];

        foreach (['thumb' => ['webp', 'image/webp'], 'view' => ['jpg', 'image/jpeg']] as $variant => [$extension, $type]) {
            $key = Photo::previewKey($this->album->id, $photo->id, $variant, $hash, $extension);
            $store->put($key, $variant.'-bytes', $type);
            $stored[] = new StoredPreview($variant, $key, 12);
        }

        $body = $this->originals->contents[$photo->original_key] ?? null;
        $crc32 = $body === null ? '1c291ca3' : hash('crc32b', $body);
        $sha256 = $body === null ? str_repeat('ab', 32) : hash('sha256', $body);

        return $this->transitions->markReady($photo, new ProcessingResult($crc32, $sha256, $width, $height, $color, $stored))
            ->load('previews');
    }
}
