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
use App\Storage\ArchiveStore;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertSame(['ftdsk: trash purge failed for 1 item(s), see the log.'], $channel->messages);

        $this->originals->down = false;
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
