<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\ExportReason;
use App\Enums\PhotoStatus;
use App\Models\AccountExport;
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\AccountExports;
use App\Services\RawTransitions;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAlertChannel;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Visų albumų eksportas (D-450…D-452, ToS 7.4): laukia ZIP dalių, įrašo duomenų failą.
 * Kada prašymas priimamas – AccountExportsTest.
 */
class ExportTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('Ceremonija/IMG_1.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    // ------------------------------------------------------------ paruošimas

    public function test_an_export_waits_for_the_zip_parts_of_every_album(): void
    {
        $second = $this->inAnotherAlbum('Krikštynos', fn () => $this->uploaded('IMG_9.jpg'));
        $export = $this->requested();

        $this->prepare('ready: 0, waiting: 1, failed: 0');
        $this->build($this->album);
        $this->prepare('ready: 0, waiting: 1, failed: 0');
        $this->assertNull($export->refresh()->ready_at);

        $this->build($second);
        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $export->refresh();
        $this->assertSame(now()->format('Y-m-d H:i:s'), $export->ready_at?->format('Y-m-d H:i:s'));
        $this->assertSame(now()->addDays(7)->format('Y-m-d H:i:s'), $export->expires_at?->format('Y-m-d H:i:s'));

        // Paruoštas antrą kartą neruošiamas.
        $this->prepare('ready: 0, waiting: 0, failed: 0');
    }

    public function test_an_album_that_is_not_published_yet_is_waited_for(): void
    {
        $this->build($this->album);
        $this->album->forceFill(['published_at' => null])->save();
        $this->requested();

        $this->prepare('ready: 0, waiting: 1, failed: 0');
    }

    public function test_blocked_trashed_and_empty_albums_do_not_hold_the_export(): void
    {
        $this->inAnotherAlbum('Užblokuota', fn () => $this->uploaded('b.jpg'))->forceFill(['blocked_at' => now()])->save();
        $this->inAnotherAlbum('Ištrinta', fn () => $this->uploaded('t.jpg'))->forceFill(['trashed_at' => now()])->save();
        $this->publishedAlbum('Tuščia');
        $this->build($this->album);
        $export = $this->requested();

        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $data = $this->data($export);
        $this->assertSame(['Vestuvės' => false, 'Užblokuota' => true, 'Tuščia' => false], array_column($data['albums'], 'blocked', 'title'));
    }

    public function test_an_unreachable_storage_leaves_the_export_for_the_next_run(): void
    {
        $this->build($this->album);
        $export = $this->requested();
        $this->originals->down = true;

        $this->artisan('ftdsk:prepare-exports')->expectsOutput('ready: 0, waiting: 0, failed: 1')->assertFailed();
        $this->assertNull($export->refresh()->ready_at);

        $this->originals->down = false;
        $this->prepare('ready: 1, waiting: 0, failed: 0');
    }

    public function test_the_command_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('ftdsk:prepare-exports')->assertSuccessful();
    }

    // ------------------------------------------------------------ duomenų failas

    public function test_the_data_file_lists_albums_photos_in_order_and_guests_without_secrets(): void
    {
        $this->account->forceFill(['display_name' => 'Jonas „Foto“', 'instagram' => 'jonas'])->save();
        $second = $this->uploaded('IMG_2.jpg');
        $deleted = $this->uploaded('IMG_3.jpg');
        $this->transitions->delete($this->album, [$deleted->id]);
        $this->album->forceFill(['password_hash' => 'slapta-maisa', 'temp_password_hash' => 'laikina-maisa', 'shot_on' => '2026-08-01'])->save();
        $raws = app(RawTransitions::class);
        $raw = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($raw->original_key, 500);
        $raws->markVerified($raws->confirmUpload($raw), str_repeat('a', 64));
        $guest = Guest::query()->create(['album_id' => $this->album->id, 'email' => 'ona@example.test']);
        $guest->marked()->attach([$this->photo->id, $deleted->id], ['created_at' => now()]);
        $this->build($this->album);
        $export = $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $data = $this->data($export);
        $this->assertSame(1, $data['format']);
        $this->assertSame(['jonas@example.com', 'jonas', 'Jonas „Foto“', 'jonas'], [
            $data['account']['email'], $data['account']['address'], $data['account']['name'], $data['account']['instagram'],
        ]);

        $album = $data['albums'][0];
        $this->assertSame(['Vestuvės', '2026-08-01', 'open', 'time'], [$album['title'], $album['date'], $album['access'], $album['order']]);
        // Kaip galerijoje: be skyriaus – pirma; ištrintos nėra.
        $this->assertSame([['', 'IMG_2.jpg'], ['Ceremonija', 'Ceremonija/IMG_1.jpg']], array_map(fn (array $photo) => [$photo['section'], $photo['name']], $album['photos']));
        $this->assertSame([$second->id, $second->bytes, $second->sha256, ['part' => 1, 'name' => 'IMG_2.jpg']], [
            $album['photos'][0]['id'], $album['photos'][0]['bytes'], $album['photos'][0]['sha256'], $album['photos'][0]['zip'],
        ]);
        $this->assertSame([['name' => 'IMG_1.CR3', 'bytes' => 500, 'sha256' => str_repeat('a', 64)]], $album['raw_files']);
        $this->assertSame('ona@example.test', $album['guests'][0]['email']);
        $this->assertSame([['id' => $this->photo->id, 'name' => 'Ceremonija/IMG_1.jpg']], $album['guests'][0]['marked']);

        $raw = $this->originals->contents[(string) $export->refresh()->manifest_key];
        foreach (['slapta-maisa', 'laikina-maisa', 'o/'.$this->account->id, 'z/'.$this->account->id, 'token'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
    }

    public function test_every_guest_is_listed_and_a_retry_leaves_one_file_under_a_known_key(): void
    {
        foreach (['ona@example.test', 'jonas@example.test'] as $email) {
            Guest::query()->create(['album_id' => $this->album->id, 'email' => $email]);
        }
        $this->build($this->album);
        $export = $this->requested();
        $key = 'e/'.$this->account->id.'/'.$export->id.'.json';

        // Failas įrašytas, o įrašas bazėje nepavyko: kartojant senas failas perrašomas, o ne paliekamas pamestas.
        $this->originals->putContents($key, 'senas');
        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $this->assertSame($key, $export->refresh()->manifest_key);
        $this->assertSame(['ona@example.test', 'jonas@example.test'], array_column($this->data($export)['albums'][0]['guests'], 'email'));
        $this->assertSame([$key], array_values(array_filter(array_keys($this->originals->objects), fn (string $stored): bool => str_starts_with($stored, 'e/'))));
    }

    public function test_photos_that_are_still_being_processed_are_waited_for(): void
    {
        $this->build($this->album);
        $this->requested();

        // Į jau supakuotą albumą įkelta dar viena: plane jos nėra, kol neapdorota.
        $late = $this->accepted('IMG_2.jpg', 'naujas turinys');
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        $this->prepare('ready: 0, waiting: 1, failed: 0');

        $this->processed($late);
        $this->prepare('ready: 0, waiting: 1, failed: 0');
        $this->build($this->album);
        $this->prepare('ready: 1, waiting: 0, failed: 0');
    }

    public function test_a_new_album_with_nothing_processed_yet_is_waited_for(): void
    {
        $this->build($this->album);
        $this->inAnotherAlbum('Nauja', fn () => $this->accepted('n.jpg'))->forceFill(['published_at' => null])->save();
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        $this->requested();

        $this->prepare('ready: 0, waiting: 1, failed: 0');
    }

    public function test_a_photo_that_could_not_be_processed_does_not_hold_the_export_but_is_listed_without_a_zip(): void
    {
        $failed = $this->accepted('sugedes.jpg');
        $failed->forceFill(['status' => PhotoStatus::Failed])->save();
        $this->build($this->album);
        $export = $this->requested();

        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $this->assertNull(collect($this->data($export)['albums'][0]['photos'])->firstWhere('name', 'sugedes.jpg')['zip']);
    }

    public function test_an_export_that_waits_too_long_alerts_the_operator_once_a_day_with_only_ids(): void
    {
        $export = $this->requested();
        $this->prepare('ready: 0, waiting: 1, failed: 0');
        $this->assertSame([], $this->alerts());

        $this->travel(49)->hours();
        $this->prepare('ready: 0, waiting: 1, failed: 0');
        $this->prepare('ready: 0, waiting: 1, failed: 0');

        $this->assertSame(['ftdsk: export '.$export->id.' of account '.$this->account->id.' is still not ready. Check its ZIP parts.'], $this->alerts());
    }

    // ------------------------------------------------------------ pagalbininkai

    /**
     * @return list<string>
     */
    private function alerts(): array
    {
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel->messages;
    }

    private function requested(): AccountExport
    {
        return app(AccountExports::class)->request($this->account, ExportReason::Regular);
    }

    private function prepare(string $output): void
    {
        $this->artisan('ftdsk:prepare-exports')->expectsOutput($output)->assertSuccessful();
    }

    private function build(Album $album): void
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();

        foreach (app(ZipReconciler::class)->reconcile($album) as $part) {
            app(ZipPartBuilder::class)->build($part);
        }
    }

    /**
     * @param  callable(): mixed  $fill
     */
    private function inAnotherAlbum(string $title, callable $fill): Album
    {
        $first = $this->album;
        $this->album = $this->publishedAlbum($title);
        $fill();
        [$this->album, $other] = [$first, $this->album];

        return $other;
    }

    /**
     * @return array<string, mixed>
     */
    private function data(AccountExport $export): array
    {
        return json_decode($this->originals->contents[(string) $export->refresh()->manifest_key], true, flags: JSON_THROW_ON_ERROR);
    }
}
