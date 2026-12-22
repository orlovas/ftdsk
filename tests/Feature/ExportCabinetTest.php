<?php

namespace Tests\Feature;

use App\Enums\ExportReason;
use App\Enums\PhotoStatus;
use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Jobs\SendExportReady;
use App\Mail\ExportReady;
use App\Models\AccountExport;
use App\Models\Album;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Services\AccountExports;
use App\Support\DisplayTime;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Visų albumų eksporto puslapis ir laiškas (D-450…D-452, ToS 7.4). Kaip eksportas paruošiamas – ExportTest.
 */
class ExportCabinetTest extends TestCase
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

    // ------------------------------------------------------------ kabinetas

    public function test_the_button_starts_an_export_and_the_page_tells_what_happens(): void
    {
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertSee(route('app.export'));
        $this->screen()->assertSee(route('app.export.store'))->assertDontSee(__('export.pending'));

        $this->ask()->assertRedirect(route('app.export'))->assertSessionHasNoErrors();
        $this->assertSame(ExportReason::Regular, AccountExport::query()->sole()->reason);
        $this->screen()->assertSee(__('export.pending'))->assertDontSee('<button class="button"', false);

        // Antras paspaudimas nieko nepakeičia.
        $this->ask()->assertSessionHasNoErrors();
        $this->assertSame(1, AccountExport::query()->count());
    }

    public function test_the_ready_page_gives_links_until_the_term_and_then_the_date_of_the_next_one(): void
    {
        $this->build($this->album);
        $export = $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $part = ZipPart::query()->where('variant', ZipVariant::Original)->sole();
        $until = $export->refresh()->expires_at;
        $next = __('export.too_soon', ['date' => DisplayTime::format($export->requested_at->copy()->addDays(30))]);

        $this->screen()->assertSee(__('export.ready', ['until' => DisplayTime::format($until)]))->assertSee(route('app.export.part', ['part' => $part->id]))->assertSee($next);

        $zip = (string) $this->get(route('app.export.part', ['part' => $part->id]))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString($part->key.'?name='.$this->album->slug.'-1.zip', $zip);
        $this->assertStringContainsString('expires='.$until?->getTimestamp(), $zip);
        $json = $this->get(route('app.export.data'))->assertRedirect();
        $this->assertStringContainsString($export->manifest_key.'?name=ftdsk-', (string) $json->headers->get('Location'));
        $this->assertStringContainsString('no-store', (string) $json->headers->get('Cache-Control'));

        $this->ask()->assertSessionHasErrors(['export' => $next]);

        $this->travelTo($until);
        $this->get(route('app.export.part', ['part' => $part->id]))->assertNotFound();
        $this->get(route('app.export.data'))->assertNotFound();
        $this->screen()->assertDontSee(route('app.export.data'))->assertSee($next);

        $this->travelTo($export->requested_at->copy()->addDays(30));
        $this->screen()->assertSee(route('app.export.store'));
    }

    public function test_nobody_else_gets_the_files(): void
    {
        $this->build($this->album);
        $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $urls = [route('app.export.data'), route('app.export.part', ['part' => ZipPart::query()->firstOrFail()->id])];
        $stranger = $this->signIn();
        app(AccountExports::class)->request($this->accountOf($stranger), ExportReason::Closure)
            ->forceFill(['ready_at' => now(), 'expires_at' => now()->addDay(), 'manifest_key' => 'e/svetimas'])->save();

        $this->asDevice($stranger)->get($urls[1])->assertNotFound();
        $this->assertStringContainsString('e/svetimas', (string) $this->asDevice($stranger)->get($urls[0])->headers->get('Location'));

        foreach ([route('app.export'), ...$urls] as $url) {
            $this->asNewBrowser()->get($url)->assertUnauthorized();
        }
    }

    public function test_a_part_of_an_album_that_has_changed_is_not_given_and_the_page_says_so(): void
    {
        $second = $this->uploaded('IMG_2.jpg');
        $this->build($this->album);
        $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $part = ZipPart::query()->where('variant', ZipVariant::Original)->sole();
        $this->screen()->assertDontSee(__('export.rebuilding'));
        $issued = $this->originals->downloadUrlsIssued;

        // Sulyginimas dar nepraėjo: eilutė tebėra „ready“, bet albume tos nuotraukos nebėra.
        $this->transitions->delete($this->album, [$second->id]);
        $this->asDevice($this->ownerDevice)->get(route('app.export.part', ['part' => $part->id]))
            ->assertRedirect(route('app.export'))->assertSessionHasErrors(['export' => __('export.changed')]);
        $this->assertSame($issued, $this->originals->downloadUrlsIssued);
        $this->screen()->assertSee(__('export.rebuilding'));

        // Albumas nurimo, bet sulyginimas ateis tik po kelių minučių.
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        $this->screen()->assertSee(__('export.rebuilding'));
        app(ZipReconciler::class)->reconcile($this->album);
        $this->screen()->assertSee(__('export.rebuilding'));

        $this->build($this->album);
        $this->screen()->assertDontSee(__('export.rebuilding'));
    }

    public function test_a_missing_part_next_to_ready_ones_is_not_hidden(): void
    {
        // Riba tokia, kad į dalį telpa po vieną nuotrauką.
        config(['ftdsk.zip.max_part_bytes' => 1500]);
        $this->uploaded('IMG_2.jpg');
        $this->build($this->album);
        $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $parts = ZipPart::query()->where('variant', ZipVariant::Original)->orderBy('number')->get();
        $this->assertCount(2, $parts);

        $parts[1]->forceFill(['state' => ZipPartState::Building])->save();

        $this->screen()->assertSee(route('app.export.part', ['part' => $parts[0]->id]))->assertSee(__('export.rebuilding'));
    }

    public function test_a_later_request_does_not_take_away_the_links_that_were_promised(): void
    {
        $this->build($this->album);
        $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        app(AccountExports::class)->request($this->account, ExportReason::Closure);

        $this->screen()->assertSee(__('export.pending'))->assertSee(route('app.export.data'));
        $this->get(route('app.export.data'))->assertRedirect();
        $this->get(route('app.export.part', ['part' => ZipPart::query()->where('variant', ZipVariant::Original)->sole()->id]))->assertRedirectContains('originals.test');
    }

    public function test_files_that_are_not_in_the_zip_are_counted_on_the_page(): void
    {
        $this->accepted('sugedes.jpg')->forceFill(['status' => PhotoStatus::Failed])->save();
        $this->build($this->album);
        $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');

        $this->screen()->assertSee(__('export.failed', ['title' => 'Vestuvės', 'count' => 1]));
    }

    public function test_galleries_with_the_same_title_are_counted_separately(): void
    {
        $first = $this->accepted('IMG_1.jpg');
        $this->accepted('IMG_2.jpg')->forceFill(['status' => PhotoStatus::Failed])->save();
        $first->forceFill(['status' => PhotoStatus::Failed])->save();
        $this->album = $this->publishedAlbum('Vestuvės');
        $this->accepted('IMG_3.jpg')->forceFill(['status' => PhotoStatus::Failed])->save();
        AccountExport::query()->create(['account_id' => $this->account->id, 'reason' => ExportReason::Regular, 'requested_at' => now()])
            ->forceFill(['ready_at' => now(), 'expires_at' => now()->addDay(), 'manifest_key' => 'e/x'])->save();

        $this->screen()->assertSee(__('export.failed', ['title' => 'Vestuvės', 'count' => 2]))->assertSee(__('export.failed', ['title' => 'Vestuvės', 'count' => 1]));
    }

    #[TestWith(['email'])]
    #[TestWith(['slug'])]
    public function test_without_an_email_or_an_address_the_export_is_not_started(string $missing): void
    {
        $this->account->forceFill([$missing => null])->save();

        $this->screen()->assertSee(__('export.email_required'))->assertDontSee('<button class="button" type="submit">'.__('export.submit'), false);
        $this->ask()->assertSessionHasErrors(['export' => __('export.email_required')]);
        $this->assertSame(0, AccountExport::query()->count());
    }

    // ------------------------------------------------------------ laiškas

    public function test_the_letter_leads_to_the_cabinet_not_to_the_files(): void
    {
        $this->build($this->album);
        $export = $this->requested();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        Mail::fake();

        (new SendExportReady($export->id))->handle();

        Mail::assertSent(ExportReady::class, function (ExportReady $mail) use ($export): bool {
            $text = $mail->render();

            return $mail->hasTo('jonas@example.com')
                && str_contains($text, route('app.export'))
                && str_contains($text, (string) DisplayTime::format($export->refresh()->expires_at))
                && ! str_contains($text, 'originals.test');
        });
    }

    public function test_a_late_letter_is_not_sent(): void
    {
        $this->build($this->album);
        $export = $this->requested();
        Mail::fake();

        (new SendExportReady($export->id))->handle();
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $this->travel(8)->days();
        (new SendExportReady($export->id))->handle();

        Mail::assertNothingSent();
    }

    public function test_the_letter_is_queued_once_when_the_export_becomes_ready(): void
    {
        $export = $this->requested();
        $this->prepare('ready: 0, waiting: 1, failed: 0');
        Queue::assertNotPushed(SendExportReady::class);

        $this->build($this->album);
        $this->prepare('ready: 1, waiting: 0, failed: 0');
        $this->prepare('ready: 0, waiting: 0, failed: 0');

        Queue::assertPushed(SendExportReady::class, 1);
        Queue::assertPushed(SendExportReady::class, fn (SendExportReady $job): bool => $job->exportId === $export->id);
    }

    public function test_the_page_names_a_blocked_gallery_that_is_left_out(): void
    {
        $this->album->forceFill(['blocked_at' => now()])->save();

        $this->screen()->assertSee(__('export.blocked', ['title' => 'Vestuvės']));
    }

    // ------------------------------------------------------------ pagalbininkai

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
     * @return TestResponse<Response>
     */
    private function screen(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get(route('app.export'))->assertOk();
    }

    /**
     * @return TestResponse<Response>
     */
    private function ask(): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->post(route('app.export.store'));
    }
}
