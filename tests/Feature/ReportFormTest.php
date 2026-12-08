<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Jobs\SendReportReceipt;
use App\Mail\ReportReceived;
use App\Models\ContentReport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAlertChannel;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-273: forma /pranesti (DSA 16 str.). Pranešimas susiejamas su galerija ir nuotrauka, jei adresas į jas veda; patvirtinimas
 * pranešėjui – per eilę, eilėje tik id; perspėjime be asmens duomenų (D-259, D-271); šlamštas neįrašomas, bet atsakymas tas pats.
 */
class ReportFormTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        Queue::fake();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_gallery_footer_links_to_the_form_with_the_gallery_address(): void
    {
        $this->ready('a.jpg');

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee(e(route('report', ['url' => $this->urlOf($this->album)])), false)
            ->assertSee('Pranešti');

        $this->get(route('report', ['url' => $this->urlOf($this->album)]))
            ->assertOk()
            ->assertSee('value="'.e($this->urlOf($this->album)).'"', false)
            ->assertSee('name="good_faith"', false)
            ->assertSee('name="started"', false)
            ->assertSee('name="homepage"', false);
    }

    public function test_a_report_is_stored_linked_to_the_photo_and_only_its_id_goes_to_the_queue_and_the_alert(): void
    {
        $photo = $this->ready('a.jpg');
        $url = '  '.strtoupper(substr($this->photoUrlOf($photo), 0, 7)).substr($this->photoUrlOf($photo), 7).'/#top';

        $this->submit([
            'url' => $url,
            'category' => 'copyright',
            'explanation' => 'Tai mano nuotrauka, paskelbta be leidimo.',
            'reporter_name' => 'Ona Žėrutė',
            'reporter_email' => ' Ona@Example.LT ',
        ])->assertRedirect(route('report'));

        $report = ContentReport::query()->sole();
        $this->assertSame($this->photoUrlOf($photo), $report->url);
        $this->assertSame($this->album->id, $report->album_id);
        $this->assertSame($photo->id, $report->photo_id);
        $this->assertSame(ReportCategory::Copyright, $report->category);
        $this->assertSame(ReportStatus::New, $report->status);
        $this->assertSame('ona@example.lt', $report->reporter_email);
        $this->assertNotNull($report->good_faith_at);

        Queue::assertPushed(SendReportReceipt::class, fn (SendReportReceipt $job): bool => $job->reportId === $report->id
            && ! str_contains(serialize($job), 'ona@example.lt'));

        $this->assertCount(1, $this->channel->messages);
        $alert = $this->channel->messages[0];
        $this->assertStringContainsString($report->id, $alert);
        $this->assertStringContainsString('copyright', $alert);
        $this->assertStringNotContainsString('URGENT', $alert);
        foreach (['ona@example.lt', 'Ona', 'Žėrutė', 'leidimo', 'jonas', $this->album->slug, 'Vestuvės', $photo->id] as $private) {
            $this->assertStringNotContainsString($private, $alert);
        }

        $this->get(route('report'))->assertOk()->assertSee('pranešimą gavome')->assertDontSee('name="good_faith"', false);
    }

    public function test_a_csam_report_needs_no_email_sends_no_receipt_and_the_alert_is_urgent(): void
    {
        $this->submit(['url' => $this->urlOf($this->album), 'category' => 'csam', 'explanation' => 'Vaikai.', 'reporter_email' => null])
            ->assertRedirect(route('report'))
            ->assertSessionHasNoErrors();

        $report = ContentReport::query()->sole();
        $this->assertNull($report->reporter_email);
        $this->assertSame($this->album->id, $report->album_id);
        $this->assertNull($report->photo_id);
        Queue::assertNotPushed(SendReportReceipt::class);
        $this->assertStringStartsWith('ftdsk URGENT: content report '.$report->id.', category csam.', $this->channel->messages[0]);
    }

    public function test_other_categories_need_an_email_and_every_report_needs_good_faith(): void
    {
        $this->submit(['category' => 'privacy', 'reporter_email' => ''])->assertSessionHasErrors('reporter_email');
        $this->submit(['good_faith' => null])->assertSessionHasErrors('good_faith');
        $this->submit(['category' => 'spam'])->assertSessionHasErrors('category');
        $this->submit(['explanation' => ''])->assertSessionHasErrors('explanation');

        $this->assertSame(0, ContentReport::query()->count());
        $this->assertSame([], $this->channel->messages);
    }

    public function test_an_address_outside_ftdsk_or_of_a_missing_gallery_is_accepted_without_a_link(): void
    {
        $this->submit(['url' => 'Example.com/Kelias/?a=1#x']);
        $this->submit(['url' => route('gallery.show', ['photographer' => 'jonas', 'gallery' => 'nera-tokios'])]);

        $reports = ContentReport::query()->orderBy('id')->get();
        $this->assertSame(['https://example.com/Kelias?a=1', route('gallery.show', ['photographer' => 'jonas', 'gallery' => 'nera-tokios'])], $reports->pluck('url')->all());
        $this->assertSame([null, null], $reports->pluck('album_id')->all());
    }

    public function test_a_filled_hidden_field_or_a_too_fast_form_looks_sent_but_nothing_is_stored(): void
    {
        $this->submit(['homepage' => 'http://spam.example'])->assertRedirect(route('report'));
        $this->submit([], wait: false)->assertRedirect(route('report'));
        $this->submit(['started' => 'not-encrypted'])->assertRedirect(route('report'));

        $this->assertSame(0, ContentReport::query()->count());
        $this->assertSame([], $this->channel->messages);
        Queue::assertNothingPushed();
    }

    public function test_one_network_can_send_only_so_many_reports_per_hour(): void
    {
        config(['ftdsk.reports.per_network_per_hour' => 2]);

        $this->submit()->assertRedirect(route('report'));
        $this->submit()->assertRedirect(route('report'));
        $this->submit()->assertStatus(429);

        $this->assertSame(2, ContentReport::query()->count());
    }

    public function test_the_receipt_names_an_ftdsk_address_but_never_a_foreign_one(): void
    {
        Mail::fake();
        $ours = $this->urlOf($this->album).'/x?a=1&b=2';
        $this->submit(['reporter_email' => 'ona@example.lt', 'url' => $ours]);
        $this->submit(['reporter_email' => 'kitas@example.lt', 'url' => 'https://spam.example/pirk?a=1&b=2']);
        [$ftdsk, $foreign] = ContentReport::query()->orderBy('id')->get()->all();
        $this->assertSame('https://spam.example/pirk?a=1&b=2', $foreign->url);

        (new SendReportReceipt($ftdsk->id))->handle();
        (new SendReportReceipt($foreign->id))->handle();

        // Tekstinis laiškas be HTML pakeitimų: „&“ lieka „&“.
        Mail::assertSent(ReportReceived::class, fn (ReportReceived $mail): bool => $mail->hasTo('ona@example.lt')
            && str_contains($mail->render(), 'Gavome jūsų pranešimą dėl turinio adresu '.$this->urlOf($this->album).'/x ('));
        Mail::assertSent(ReportReceived::class, fn (ReportReceived $mail): bool => $mail->hasTo('kitas@example.lt')
            && str_contains($mail->render(), 'dėl jūsų nurodyto turinio')
            && ! str_contains($mail->render(), 'spam.example'));
    }

    public function test_old_reports_are_deleted_after_three_years_from_the_decision_or_from_receipt(): void
    {
        $this->submit();
        $this->submit();
        $this->submit();
        $this->submit();
        [$undecidedOld, $decidedRecently, $fresh, $decidedOld] = ContentReport::query()->orderBy('id')->get()->all();
        $undecidedOld->forceFill(['created_at' => now()->subYears(3)->subDay()])->save();
        $decidedRecently->forceFill(['created_at' => now()->subYears(4), 'decided_at' => now()->subYears(2)])->save();
        $decidedOld->forceFill(['created_at' => now()->subYears(4), 'decided_at' => now()->subYears(3)->subDay()])->save();

        $this->artisan('ftdsk:prune-reports --dry-run')->expectsOutput('would delete 2 report(s)')->assertSuccessful();
        $this->assertSame(4, ContentReport::query()->count());
        $this->artisan('ftdsk:prune-reports')->expectsOutput('deleted 2 report(s)')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$decidedRecently->id, $fresh->id], ContentReport::query()->pluck('id')->all());

        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ftdsk:prune-reports'));
        $this->assertNotNull($event);
        $this->assertSame('30 2 * * *', $event->expression);
    }

    /**
     * @param  array<string, string|null>  $input
     */
    private function submit(array $input = [], bool $wait = true): TestResponse
    {
        // Tas pats, ką įrašo forma (ReportController::create): pildymo pradžia, užšifruota.
        $started = Crypt::encryptString((string) now()->getTimestamp());

        if ($wait) {
            $this->travel((int) config('ftdsk.reports.min_fill_seconds'))->seconds();
        }

        return $this->from(route('report'))->post(route('report.store'), array_filter([
            'url' => 'https://example.com/x',
            'category' => 'other',
            'explanation' => 'Paaiškinimas.',
            'reporter_email' => 'ona@example.lt',
            'good_faith' => '1',
            'started' => $started,
            ...$input,
        ], fn (?string $value): bool => $value !== null));
    }
}
