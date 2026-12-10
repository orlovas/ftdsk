<?php

declare(strict_types=1);

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Media\MediaRegistry;
use App\Models\Album;
use App\Models\Invite;
use App\Models\Photo;
use App\Models\Preview;
use App\Services\AlbumCreator;
use App\Services\AlbumPublisher;
use App\Services\InviteActivator;
use App\Services\InviteIssuer;
use App\Services\PreviewWriter;
use App\Support\SecretToken;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Jcupitt\Vips\Image;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$suffix = bin2hex(random_bytes(4));
$slug = 'zap-'.$suffix;

/** @var InviteIssuer $inviteIssuer */
$inviteIssuer = $app->make(InviteIssuer::class);
$chromeInvite = $inviteIssuer->issue(Plan::Free, slug: $slug);
$account = $chromeInvite['invite']->account;
if ($account === null) {
    throw new RuntimeException('Expected account to be created with invite.');
}

$account->email = $slug.'@example.test';
$account->email_verified_at = Carbon::now();
$account->display_name = 'ZAP Test Photographer';
$account->save();

$scanToken = SecretToken::generate();
$scanInvite = new Invite([
    'token_hash' => SecretToken::hash($scanToken),
    'plan' => Plan::Free,
    'max_devices' => (int) config('ftdsk.invite.max_devices'),
    'expires_at' => Carbon::now()->addDay(),
]);
$scanInvite->account()->associate($account);
$scanInvite->save();

/** @var InviteActivator $inviteActivator */
$inviteActivator = $app->make(InviteActivator::class);
$rawDeviceToken = $inviteActivator->activate($scanInvite, 'ZAP-Baseline/1.0');

/** @var Encrypter $encrypter */
$encrypter = $app->make(Encrypter::class);
$cookieName = DeviceCookie::name();
$encryptedDeviceCookie = $encrypter->encrypt(
    CookieValuePrefix::create($cookieName, $encrypter->getKey()).$rawDeviceToken,
    false,
);

/** @var AlbumCreator $albumCreator */
$albumCreator = $app->make(AlbumCreator::class);
$openAlbum = $albumCreator->createDraft($account, 'ZAP Open Gallery');
$lockedAlbum = $albumCreator->createDraft($account, 'ZAP Locked Gallery');
$lockedAlbum->access_mode = AccessMode::Password;
$lockedAlbum->password_hash = Hash::make('zap-secret-pass');
$lockedAlbum->save();

$jpegBytes = Image::black(64, 48, ['bands' => 3])
    ->copy(['interpretation' => 'srgb'])
    ->writeToBuffer('.jpg');

$tmp = tmpfile();
if ($tmp === false) {
    throw new RuntimeException('Cannot create temporary image file.');
}
$meta = stream_get_meta_data($tmp);
$tmpPath = $meta['uri'] ?? null;
if (! is_string($tmpPath) || $tmpPath === '') {
    fclose($tmp);
    throw new RuntimeException('Cannot resolve temporary image path.');
}
fwrite($tmp, $jpegBytes);
fflush($tmp);

/** @var MediaRegistry $media */
$media = $app->make(MediaRegistry::class);
/** @var PreviewWriter $writer */
$writer = $app->make(PreviewWriter::class);

$rendered = $media->handlerFor('image')->render($tmpPath);
fclose($tmp);

$sha256 = hash('sha256', $jpegBytes);
$crc32 = hash('crc32b', $jpegBytes);
$byteSize = strlen($jpegBytes);

$quietOffset = (int) config('ftdsk.publication.quiet_minutes') + 5;
$settledAt = Carbon::now()->subMinutes($quietOffset);

$createReadyPhoto = function (Album $album, int $seq) use ($rendered, $writer, $sha256, $crc32, $byteSize, $settledAt): Photo {
    $photo = new Photo;
    $photo->id = $photo->newUniqueId();
    $photo->album_id = $album->id;
    $photo->status = PhotoStatus::Ready;
    $photo->kind = 'image';
    $photo->original_key = Photo::originalKey($album, $photo->id);
    $photo->original_name = sprintf('IMG_%04d.jpg', $seq);
    $photo->bytes_declared = $byteSize;
    $photo->bytes = $byteSize;
    $photo->uploaded_seq = $seq;
    $photo->crc32 = $crc32;
    $photo->sha256 = $sha256;
    $photo->width = $rendered->width;
    $photo->height = $rendered->height;
    $photo->avg_color = $rendered->avgColor;
    $photo->upload_expires_at = Carbon::now()->addHour();
    $photo->created_at = $settledAt;
    $photo->updated_at = $settledAt;
    $photo->timestamps = false;
    $photo->save();

    foreach ($writer->store($photo, $rendered->previews) as $stored) {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = $stored->variant;
        $preview->key = $stored->key;
        $preview->bytes = $stored->bytes;
        $preview->save();
    }

    return $photo;
};

$firstPhoto = $createReadyPhoto($openAlbum, 1);
$createReadyPhoto($openAlbum, 2);
$createReadyPhoto($lockedAlbum, 1);

$account->bytes_originals = $byteSize * 3;
$account->save();

/** @var AlbumPublisher $publisher */
$publisher = $app->make(AlbumPublisher::class);
$published = $publisher->publishFinished($account);
if ($published !== 2) {
    throw new RuntimeException("Expected 2 published albums, got {$published}.");
}

$payload = [
    'public_paths' => [
        '/',
        '/en',
        '/registracija',
        '/login',
        '/pranesti',
        '/salygos',
        "/{$slug}/{$openAlbum->slug}",
        "/{$slug}/{$openAlbum->slug}/{$firstPhoto->id}",
        "/{$slug}/{$openAlbum->slug}/zip",
        "/{$slug}/{$lockedAlbum->slug}",
    ],
    'cabinet_paths' => [
        '/app',
        '/app/albums/new',
        "/app/albums/{$openAlbum->id}",
        "/app/albums/{$openAlbum->id}/access",
        "/app/albums/{$openAlbum->id}/share",
        '/app/profile',
        '/app/devices',
    ],
    'invite_path' => '/invite/'.$chromeInvite['token'],
    'device_cookie_name' => $cookieName,
    'device_cookie_value' => $encryptedDeviceCookie,
];

echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
