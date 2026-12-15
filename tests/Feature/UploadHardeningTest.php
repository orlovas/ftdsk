<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Exceptions\AlbumBlocked;
use App\Exceptions\QuotaExceeded;
use App\Models\RawFile;
use App\Processing\ProcessingResult;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Services\RawIntake;
use App\Services\RawTransitions;
use App\Services\UploadIntake;
use App\Uploads\DeclaredFile;
use App\Uploads\RawSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UploadHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_known_sha256_skips_storage_read_and_unverified_checks_are_rate_limited(): void
    {
        $device = $this->signIn(Plan::Plus);
        $account = $this->accountOf($device);
        $album = app(AlbumCreator::class)->createDraft($account, 'Testai');
        $transitions = app(PhotoTransitions::class);
        $rawTransitions = app(RawTransitions::class);

        $photo = $transitions->startUpload($album, new DeclaredFile('a.jpg', 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);
        $photo = $transitions->verifyUpload($photo);
        $photoSha = str_repeat('a', 64);
        $transitions->markReady($photo, new ProcessingResult('00000000', $photoSha, 100, 100, '#112233', []));
        $photo = $photo->refresh();

        $raw = $rawTransitions->startUpload($album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raw = $rawTransitions->confirmUpload($raw);
        $rawSha = str_repeat('b', 64);
        $rawTransitions->markVerified($raw, $rawSha);
        $raw = $raw->refresh();

        // Objekto turinio atmintyje nėra: bet koks OriginalStore::read() mestų OriginalStoreUnavailable (503).
        $this->asDevice($device)
            ->postJson(route('app.albums.photos.uploaded', [$album, $photo]), ['sha256' => str_repeat('c', 64)])
            ->assertOk()
            ->assertJsonPath('stored', false)
            ->assertJsonPath('different', true)
            ->assertJsonPath('retry', false);

        $this->asDevice($device)
            ->postJson(route('app.albums.photos.uploaded', [$album, $photo]), ['sha256' => $photoSha])
            ->assertOk()
            ->assertJsonPath('stored', true)
            ->assertJsonMissingPath('different');

        $this->asDevice($device)
            ->postJson(route('app.albums.raw.uploaded', [$album, $raw]), ['sha256' => str_repeat('d', 64)])
            ->assertOk()
            ->assertExactJson(['status' => 'different']);

        $this->asDevice($device)
            ->postJson(route('app.albums.raw.uploaded', [$album, $raw]), ['sha256' => $rawSha])
            ->assertOk()
            ->assertExactJson(['status' => 'ready']);

        $unverified = $transitions->startUpload($album, new DeclaredFile('b.jpg', 10), now()->addHour());
        $this->originals->putContents($unverified->original_key, '0123456789');
        $unverified = $transitions->verifyUpload($unverified);

        $limit = (int) config('ftdsk.rate_limits.content_checks_per_minute');

        for ($i = 0; $i < $limit; $i++) {
            $this->asDevice($device)
                ->postJson(route('app.albums.photos.uploaded', [$album, $unverified]), ['sha256' => str_repeat('e', 64)])
                ->assertOk()
                ->assertJsonPath('different', true);
        }

        $this->asDevice($device)
            ->postJson(route('app.albums.photos.uploaded', [$album, $unverified]), ['sha256' => str_repeat('e', 64)])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_expired_plus_raw_restore_respects_cap_and_skips_unfinished_uploads(): void
    {
        $mb = 1024 * 1024;
        $device = $this->signIn(Plan::Free);
        $account = $this->accountOf($device);
        $account->forceFill(['raw_quota_bytes' => 2 * $mb])->save();
        $album = app(AlbumCreator::class)->createDraft($account, 'RAW');
        $rawTransitions = app(RawTransitions::class);

        $makeReady = function (string $name, int $bytes) use ($album, $rawTransitions): RawFile {
            $raw = $rawTransitions->startUpload($album, $name, $bytes, now()->addHour());
            $this->originals->put($raw->original_key, $bytes);

            return $rawTransitions->confirmUpload($raw);
        };

        $trashedOver = $makeReady('over.cr3', $mb);
        $rawTransitions->delete($album, [$trashedOver->id]);
        $makeReady('live.cr3', (int) (1.5 * $mb));

        try {
            $rawTransitions->restore($album, [$trashedOver->id]);
            $this->fail('Turėjo viršyti atkūrimo ribą.');
        } catch (QuotaExceeded) {
            $this->assertNotNull($trashedOver->refresh()->deleted_at);
        }

        $within = $makeReady('within.cr3', 200_000);
        $rawTransitions->delete($album, [$within->id]);
        $this->assertSame(1, $rawTransitions->restore($album, [$within->id]));
        $this->assertNull($within->refresh()->deleted_at);

        $uploaded = $makeReady('uploaded.cr3', 100_000);
        $unfinished = $rawTransitions->startUpload($album, 'unfinished.cr3', 100_000, now()->addHour());
        $at = now()->addMinute();
        $rawTransitions->deleteWithAlbum($album, $at);

        $rawTransitions->restoreWithAlbum($album, $at);
        $this->assertNull($uploaded->refresh()->deleted_at);
        $this->assertNotNull($unfinished->refresh()->deleted_at);
    }

    public function test_uploading_photos_cannot_be_deleted_via_photo_delete_endpoint(): void
    {
        $device = $this->signIn();
        $album = app(AlbumCreator::class)->createDraft($this->accountOf($device), 'Juodraštis');
        $uploading = app(PhotoTransitions::class)->startUpload($album, new DeclaredFile('a.jpg', 1000), now()->addHour());

        $this->asDevice($device)
            ->post(route('app.albums.photos.delete', $album), ['photos' => [$uploading->id], 'confirm' => '1'])
            ->assertRedirect(route('app.albums.photos', $album))
            ->assertSessionHas('photos_deleted', 0);

        $this->assertSame(PhotoStatus::Uploading, $uploading->refresh()->status);
        $this->assertNull($uploading->deleted_at);
    }

    public function test_locked_gallery_hides_raw_availability(): void
    {
        foreach ([[Plan::Plus, true], [Plan::Free, false]] as [$plan, $rawForGuests]) {
            $device = $this->signIn($plan);
            $account = $this->accountOf($device);
            $account->forceFill(['slug' => 'photog-'.$plan->value])->save();
            $album = app(AlbumCreator::class)->createDraft($account, 'Galerija');
            $album->forceFill([
                'published_at' => now(),
                'access_mode' => AccessMode::Password,
                'password_hash' => Hash::make('slaptas'),
                'raw_for_guests' => $rawForGuests,
            ])->save();

            $this->asNewBrowser()
                ->get(route('gallery.raw', ['photographer' => $account->slug, 'gallery' => $album->slug]))
                ->assertRedirect(route('gallery.show', ['photographer' => $account->slug, 'gallery' => $album->slug]));
        }
    }

    public function test_raw_signature_rejects_arbitrary_utf16_bom_prefixes_for_xmp(): void
    {
        $this->assertFalse(RawSignature::matches('xmp', "\xFF\xFE\x01\x02"));
        $this->assertFalse(RawSignature::matches('xmp', "\xFE\xFF\x01\x02"));
        $this->assertFalse(RawSignature::matches('xmp', 'MZbinary'));

        $this->assertTrue(RawSignature::matches('xmp', "\xFF\xFE<\x00x\x00:"));
        $this->assertTrue(RawSignature::matches('xmp', "\xFF\xFE \x00<\x00?"));
        $this->assertTrue(RawSignature::matches('xmp', "\xFE\xFF\x00<\x00x\x00:"));
        $this->assertTrue(RawSignature::matches('xmp', "\xFE\xFF\x00\n\x00<\x00x"));
        $this->assertTrue(RawSignature::matches('xmp', "\xEF\xBB\xBF  <x:xmpmeta"));
    }

    public function test_blocked_album_refuses_photo_and_raw_uploads(): void
    {
        $device = $this->signIn(Plan::Plus);
        $account = $this->accountOf($device);
        $album = app(AlbumCreator::class)->createDraft($account, 'Užblokuotas');
        $photo = app(PhotoTransitions::class)->startUpload($album, new DeclaredFile('a.jpg', 1000), now()->addHour());
        $raw = app(RawTransitions::class)->startUpload($album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($photo->original_key, 1000);
        $this->originals->put($raw->original_key, 500);

        $album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();
        $this->originals->uploadSizes = [];

        $this->asDevice($device)
            ->postJson(route('app.albums.uploads.plan', $album), ['files' => [['name' => 'new.jpg', 'size' => 100]]])
            ->assertForbidden();
        $this->asDevice($device)
            ->postJson(route('app.albums.uploads.open', $album), ['files' => [['name' => 'new.jpg', 'size' => 100]]])
            ->assertForbidden();
        $this->asDevice($device)
            ->postJson(route('app.albums.photos.uploaded', [$album, $photo]))
            ->assertForbidden();

        $this->asDevice($device)
            ->postJson(route('app.albums.raw.plan', $album), ['files' => [['name' => 'new.cr3', 'size' => 100]]])
            ->assertForbidden();
        $this->asDevice($device)
            ->postJson(route('app.albums.raw.open', $album), ['files' => [['name' => 'new.cr3', 'size' => 100]]])
            ->assertForbidden();
        $this->asDevice($device)
            ->postJson(route('app.albums.raw.uploaded', [$album, $raw]))
            ->assertForbidden();

        $this->assertSame([], $this->originals->uploadSizes);
        $this->assertSame(1, $album->photos()->count());
        $this->assertSame(1, $album->rawFiles()->count());
        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);
        $this->assertNull($raw->refresh()->uploaded_at);

        $uploadIntake = app(UploadIntake::class);
        $rawIntake = app(RawIntake::class);
        $files = [new DeclaredFile('new.jpg', 100)];
        $rawFiles = [new DeclaredFile('new.cr3', 100)];

        foreach ([
            fn () => $uploadIntake->plan($album->refresh(), $files),
            fn () => $uploadIntake->open($album->refresh(), $files),
            fn () => $rawIntake->plan($album->refresh(), $rawFiles),
            fn () => $rawIntake->open($album->refresh(), $rawFiles),
        ] as $call) {
            try {
                $call();
                $this->fail('Blocked album should throw AlbumBlocked.');
            } catch (AlbumBlocked) {
                $this->addToAssertionCount(1);
            }
        }

        $this->asDevice($device)->get(route('app.albums.show', $album))
            ->assertOk()
            ->assertDontSee('id="upload-drop"', false);

        $this->asDevice($device)->get(route('app.albums.raw', $album))
            ->assertOk()
            ->assertDontSee('id="raw-config"', false);
    }
}
