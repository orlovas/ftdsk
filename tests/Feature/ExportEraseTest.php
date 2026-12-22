<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\ExportReason;
use App\Models\AccountExport;
use App\Models\Guest;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Services\AccountExports;
use App\Services\PhotoArchiver;
use App\Services\TrashPurger;
use App\Storage\ArchiveStore;
use App\Storage\ExportKey;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeArchiveStore;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Eksporto duomenų failas (JSON su svečių el. paštais) ištrinamas pasibaigus nuorodoms (D-502, trečia 2 invarianto išimtis).
 */
class ExportEraseTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeArchiveStore $archive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
        config(['ftdsk.archive.host' => 'archive.test']);
        $this->uploaded('IMG_1.jpg');
        Guest::query()->create(['album_id' => $this->album->id, 'email' => 'ona@example.test']);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /**
     * Jungiklis FTDSK_TRASH_PURGE saugo nuotraukas. Pagal nutylėjimą jis išjungtas, o svečių adresai turi dingti ir tada.
     */
    #[DataProvider('switches')]
    public function test_the_data_file_is_erased_after_its_links_expire_whatever_the_trash_switch_says(bool $enabled): void
    {
        config(['ftdsk.trash.purge_enabled' => $enabled]);
        $export = $this->ready();
        $key = (string) $export->manifest_key;
        $this->assertStringContainsString('ona@example.test', $this->originals->contents[$key]);

        $this->travelTo($export->expires_at?->copy()->subSecond());
        $this->purge('exports: 0');
        $this->assertArrayHasKey($key, $this->originals->objects);
        $this->assertSame($key, $export->refresh()->manifest_key);

        $this->travelTo($export->expires_at);
        $this->artisan('ftdsk:purge-trash --dry-run')->expectsOutputToContain('exports: 1')->assertSuccessful();
        $this->assertArrayHasKey($key, $this->originals->objects);

        $this->purge('exports: 1');
        $this->assertArrayNotHasKey($key, $this->originals->objects);
        $this->assertNull($export->refresh()->manifest_key);
        // Kada paruošta, lieka: iš to skaičiuojama kito prašymo riba.
        $this->assertNotNull($export->ready_at);

        $this->purge('exports: 0');
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function switches(): array
    {
        return ['trash purge on' => [true], 'trash purge off' => [false]];
    }

    public function test_only_the_data_file_goes_the_zip_parts_of_the_guests_stay(): void
    {
        config(['ftdsk.trash.purge_enabled' => true]);
        $export = $this->ready();
        $before = array_keys($this->originals->objects);
        $this->travelTo($export->expires_at);

        $this->purge('exports: 1');

        $this->assertSame([$export->manifest_key], array_values(array_diff($before, array_keys($this->originals->objects))));
        $part = ZipPart::query()->firstOrFail();
        $this->assertSame('ready', $part->state->value);
        $this->assertArrayHasKey($part->key, $this->originals->objects);
    }

    public function test_an_export_that_is_still_being_prepared_is_not_touched(): void
    {
        $this->ready();
        $waiting = app(AccountExports::class)->request($this->account, ExportReason::Closure);
        $key = 'e/'.$this->account->id.'/'.$waiting->id.'.json';
        $this->originals->putContents($key, 'dar nepaskelbtas');
        $this->travel(30)->days();

        $this->purge('exports: 1');

        $this->assertArrayHasKey($key, $this->originals->objects);
    }

    public function test_an_unreachable_store_leaves_the_file_for_the_next_run_and_alerts_the_operator(): void
    {
        $export = $this->ready();
        $key = (string) $export->manifest_key;
        $this->travelTo($export->expires_at);
        $this->originals->down = true;

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('exports: 0')->assertFailed();

        $this->assertSame($key, $export->refresh()->manifest_key);
        $channel = app(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);
        $this->assertSame(['ftdsk: trash purge failed for 1 item(s), of them exports: 1. See the log.'], $channel->messages);

        $this->originals->down = false;
        $this->purge('exports: 1');
        $this->assertArrayNotHasKey($key, $this->originals->objects);
    }

    public function test_every_expired_file_is_erased_and_counted(): void
    {
        $keys = array_map(fn (int $day): string => (string) $this->expired($day)->manifest_key, [1, 2, 3]);

        $this->purge('exports: 3');

        $this->assertSame([], array_values(array_intersect($keys, array_keys($this->originals->objects))));
        $this->assertSame(0, app(AccountExports::class)->expired()->count());
    }

    public function test_after_five_failures_in_a_row_it_stops_and_the_next_run_starts_afresh(): void
    {
        foreach (range(1, 7) as $day) {
            $this->expired($day);
        }
        $this->originals->down = true;
        $purger = app(TrashPurger::class);

        $this->assertSame(['exports' => 0, 'failed' => 5], $purger->purgeExports());

        $this->originals->down = false;
        $this->assertSame(['exports' => 7, 'failed' => 0], $purger->purgeExports());
    }

    public function test_an_already_missing_file_is_only_marked(): void
    {
        // Ištrinta, bet įrašas bazėje nepavyko: kartojant objekto nebėra.
        $export = $this->expired(1);
        unset($this->originals->objects[(string) $export->manifest_key]);

        $this->purge('exports: 1');

        $this->assertNull($export->refresh()->manifest_key);
    }

    public function test_a_key_outside_the_export_area_is_never_erased(): void
    {
        $original = Photo::query()->sole()->original_key;
        $export = $this->expired(1);
        $export->forceFill(['manifest_key' => $original])->save();

        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain('exports: 0')->assertFailed();

        $this->assertArrayHasKey($original, $this->originals->objects);
    }

    public function test_a_misconfigured_alert_channel_does_not_stop_the_erasing(): void
    {
        $export = $this->expired(1);
        $key = (string) $export->manifest_key;
        $this->app->bind(AlertChannel::class, fn () => throw new InvalidArgumentException('No token.'));

        $this->purge('exports: 1');

        $this->assertArrayNotHasKey($key, $this->originals->objects);
    }

    public function test_the_data_file_never_reaches_the_second_store(): void
    {
        $export = $this->ready();
        $photo = Photo::query()->sole();
        app(PhotoArchiver::class)->archive($photo);

        $this->assertSame([$photo->original_key], array_keys($this->archive->contents));
        $this->assertArrayHasKey((string) $export->manifest_key, $this->originals->objects);
    }

    /**
     * ToS 7.7 ir 8.1 klientui duoda 90 dienų, o failas gyvena 7: ištrynus operatorius pradeda naują, ir duomenys vėl yra.
     */
    #[DataProvider('operatorReasons')]
    public function test_after_erasing_the_operator_can_start_the_same_export_again(ExportReason $reason): void
    {
        $first = $this->ready($reason);
        $this->travelTo($first->expires_at);
        $this->purge('exports: 1');

        $second = $this->ready($reason);

        $this->assertNotSame($first->id, $second->id);
        $this->assertStringContainsString('ona@example.test', $this->originals->contents[(string) $second->manifest_key]);
        $this->assertTrue(app(AccountExports::class)->available($this->account)?->is($second));
    }

    /**
     * @return array<string, array{ExportReason}>
     */
    public static function operatorReasons(): array
    {
        return ['closure' => [ExportReason::Closure], 'termination' => [ExportReason::Termination]];
    }

    /** Pasibaigęs eksportas be viso paruošimo: failas saugykloje ir eilutė. */
    private function expired(int $daysAgo): AccountExport
    {
        $export = new AccountExport;
        $export->forceFill(['account_id' => $this->account->id, 'reason' => ExportReason::Regular, 'requested_at' => now()->subDays($daysAgo + 7),
            'ready_at' => now()->subDays($daysAgo + 7), 'expires_at' => now()->subDays($daysAgo)])->save();
        $export->forceFill(['manifest_key' => (new ExportKey($export))->value])->save();
        $this->originals->putContents((string) $export->manifest_key, 'ona@example.test');

        return $export;
    }

    private function purge(string $output): void
    {
        $this->artisan('ftdsk:purge-trash')->expectsOutputToContain($output)->assertSuccessful();
    }

    private function ready(ExportReason $reason = ExportReason::Regular): AccountExport
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();

        foreach (app(ZipReconciler::class)->reconcile($this->album) as $part) {
            app(ZipPartBuilder::class)->build($part);
        }

        $export = app(AccountExports::class)->request($this->account, $reason);
        $this->artisan('ftdsk:prepare-exports')->expectsOutputToContain('ready: 1')->assertSuccessful();

        return $export->refresh();
    }
}
