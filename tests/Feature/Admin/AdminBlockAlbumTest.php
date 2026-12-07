<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\ZipPartState;
use App\Jobs\SendAlbumBlockedNotice;
use App\Jobs\SendReportDecision;
use App\Mail\AlbumBlocked;
use App\Mail\ReportDecided;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Models\Album;
use App\Models\ContentReport;
use App\Models\ZipPart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * R2 (D-272, D-305): operatorius užblokuoja galeriją iš pranešimo ar albumo kortelės ir nuima blokavimą. Owner, šviežias
 * kodas, priežastis privaloma; ZIP dalys atšaukiamos; laiškai fotografui (DSA 17 str.) ir pranešėjui – per eilę, tik id;
 * žurnale be priežasties teksto; perspėjime tik veiksmas ir id.
 */
class AdminBlockAlbumTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        Queue::fake();
    }

    public function test_the_owner_blocks_from_the_report_card_and_the_report_is_decided(): void
    {
        $album = $this->publishedAlbum();
        $report = $this->report($album);
        $admin = $this->signInAs(AdminRole::Owner);

        $this->get('/admin/reports/'.$report->id)->assertOk()->assertSee(route('admin.albums.block', ['id' => $album->id]), false);

        $zipPart = $this->zipPart($album);
        $this->block($album, 'Svetimos nuotraukos be leidimo.', $report->id)
            ->assertRedirect('/admin/reports/'.$report->id);

        $album->refresh();
        $this->assertNotNull($album->blocked_at);
        $this->assertSame('Svetimos nuotraukos be leidimo; pagrindas – sąlygų skyrius „Kas negalima“', $album->blocked_reason);
        $this->assertSame(ZipPartState::Deleted, $zipPart->refresh()->state);
        $this->assertSame($report->id, $album->blocked_report_id);
        $this->assertSame(1, (int) $album->epoch);
        $this->assertNull(Album::query()->published()->find($album->id));

        $report->refresh();
        $this->assertSame(ReportStatus::Actioned, $report->status);
        $this->assertSame($admin->id, $report->decided_by_admin_id);
        $this->assertNotNull($report->decided_at);
        $this->assertSame('sąlygų skyrius „Kas negalima“', $report->decision_note);

        $entry = ActionLogEntry::query()->where('action', LoggedAction::AlbumBlocked->value)->sole();
        $this->assertSame(['report_id' => $report->id], $entry->meta);
        $this->assertSame($album->id, $entry->target_id);

        Queue::assertPushed(SendAlbumBlockedNotice::class, fn (SendAlbumBlockedNotice $job): bool => $job->albumId === $album->id);
        Queue::assertPushed(SendReportDecision::class, fn (SendReportDecision $job): bool => $job->reportId === $report->id);

        $alert = $this->channel->messages[count($this->channel->messages) - 1];
        $this->assertSame('ftdsk admin: block_album by admin '.$admin->id.', album '.$album->id.'.', $alert);

        // Antras kartas nieko nekeičia ir laiškų nebesiunčia.
        $this->travel(30)->seconds();
        $this->block($album, 'Dar kartą.', null)->assertRedirect('/admin/albums/'.$album->id);
        $this->assertStringStartsWith('Svetimos nuotraukos be leidimo;', (string) $album->refresh()->blocked_reason);
        Queue::assertPushed(SendAlbumBlockedNotice::class, 1);

        // Jau išspręstas pranešimas antrą kartą nesprendžiamas (ir pranešėjas antro laiško negauna).
        $album->forceFill(['blocked_at' => null, 'blocked_reason' => null, 'blocked_report_id' => null])->save();
        $this->travel(30)->seconds();
        $this->block($album, 'Kita.', $report->id)->assertStatus(409);
        Queue::assertPushed(SendReportDecision::class, 1);
    }

    public function test_a_reason_and_the_owner_role_are_required_and_a_report_of_another_album_is_refused(): void
    {
        $album = $this->publishedAlbum();
        $other = $this->report($this->album($this->account('petras'), 'Kita'));

        $this->signInAs(AdminRole::Support);
        $this->block($album, 'Priežastis', null)->assertForbidden();
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();

        $this->signInAs(AdminRole::Owner, 'boss@example.lt');
        $this->block($album, '  ', null)->assertSessionHasErrors('facts');
        $this->travel(30)->seconds();
        $this->post('/admin/albums/'.$album->id.'/block', ['facts' => 'A', 'basis' => 'B'])->assertSessionHasErrors('code');
        $this->travel(30)->seconds();
        $this->block($album, 'Priežastis', $other->id)->assertNotFound();

        $this->assertNull($album->refresh()->blocked_at);
        $this->assertSame(ReportStatus::New, $other->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_the_owner_unblocks_from_the_album_card(): void
    {
        $album = $this->publishedAlbum();
        $admin = $this->signInAs(AdminRole::Owner);
        $this->block($album, 'Priežastis.', null)->assertRedirect('/admin/albums/'.$album->id);

        $this->get('/admin/albums')->assertOk()->assertSee(route('admin.albums.show', ['id' => $album->id]), false);
        $this->get('/admin/albums/'.$album->id)->assertOk()->assertSee('Priežastis; pagrindas')->assertSee(route('admin.albums.unblock', ['id' => $album->id]), false);

        $this->travel(30)->seconds();
        $this->post('/admin/albums/'.$album->id.'/unblock', ['code' => $this->code()])->assertRedirect('/admin/albums/'.$album->id);

        $album->refresh();
        $this->assertNull($album->blocked_at);
        $this->assertNull($album->blocked_reason);
        $this->assertNotNull(Album::query()->published()->find($album->id));
        $this->assertSame(1, ActionLogEntry::query()->where('action', LoggedAction::AlbumUnblocked->value)->where('actor_id', $admin->id)->count());
        $this->assertSame(1, ActionLogEntry::query()->where('action', LoggedAction::ViewAlbum->value)->count());

        // Laiškas fotografui, pastatytas prieš nuėmimą, nuėmus nebesiunčiamas.
        Mail::fake();
        (new SendAlbumBlockedNotice($album->id))->handle();
        Mail::assertNothingSent();
    }

    public function test_pruning_the_report_keeps_the_block(): void
    {
        $album = $this->publishedAlbum();
        $report = $this->report($album);
        $this->signInAs(AdminRole::Owner);
        $this->block($album, 'Priežastis.', $report->id);
        $this->travel(4)->years();

        $this->artisan('ftdsk:prune-reports')->expectsOutput('deleted 1 report(s)')->assertSuccessful();

        $album->refresh();
        $this->assertNotNull($album->blocked_at);
        $this->assertNull($album->blocked_report_id);
    }

    public function test_the_letters_follow_the_templates_and_go_only_to_the_photographer_and_the_reporter(): void
    {
        Mail::fake();
        $album = $this->publishedAlbum();
        $report = $this->report($album);
        $this->signInAs(AdminRole::Owner);
        $this->block($album, 'Svetimos nuotraukos.', $report->id);

        (new SendAlbumBlockedNotice($album->id))->handle();
        (new SendReportDecision($report->id))->handle();

        Mail::assertSent(AlbumBlocked::class, fn (AlbumBlocked $mail): bool => $mail->hasTo('jonas@example.lt')
            && $mail->hasReplyTo('hello@jodians.com')
            && str_contains($mail->render(), 'Jūsų galerija „Vestuvės“ ('.rtrim((string) config('app.url'), '/').'/jonas/'.$album->slug.') užblokuota')
            && str_contains($mail->render(), 'Kodėl: Svetimos nuotraukos; pagrindas – sąlygų skyrius „Kas negalima“. Sprendimą priėmė žmogus'));
        Mail::assertSent(ReportDecided::class, fn (ReportDecided $mail): bool => $mail->hasTo('ona@example.lt')
            && str_contains($mail->render(), 'Sprendimas: galerija užblokuota. Priežastis: sąlygų skyrius „Kas negalima“. Jei nesutinkate')
            && ! str_contains($mail->render(), 'Svetimos'));
        Mail::assertSentCount(2);
    }

    private function publishedAlbum(): Album
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $album->forceFill(['published_at' => now()])->save();

        return $album;
    }

    private function report(Album $album): ContentReport
    {
        return ContentReport::query()->create([
            'url' => 'https://ftd.sk/x',
            'album_id' => $album->id,
            'category' => ReportCategory::Copyright,
            'explanation' => 'Mano nuotraukos.',
            'reporter_email' => 'ona@example.lt',
            'good_faith_at' => now(),
        ] + ['status' => ReportStatus::New]);
    }

    private function signInAs(AdminRole $role, string $email = self::ADMIN_EMAIL): Admin
    {
        $admin = Admin::findByEmail($email) ?? $this->createAdmin($email);
        $admin->role = $role;
        $admin->save();
        $this->loginAsAdmin($email)->assertRedirect('/admin');
        $this->travel(30)->seconds();

        return $admin;
    }

    private function zipPart(Album $album): ZipPart
    {
        $part = new ZipPart;
        $part->forceFill([
            'album_id' => $album->id,
            'number' => 1,
            'manifest_hash' => str_repeat('a', 64),
            'key' => 'z/test.zip',
            'bytes' => 1,
            'files' => 1,
            'epoch' => 0,
            'state' => ZipPartState::Ready,
            'first_seq' => 1,
            'last_seq' => 1,
        ])->save();

        return $part;
    }

    private function block(Album $album, string $facts, ?string $reportId): TestResponse
    {
        return $this->from('/admin/albums/'.$album->id)->post('/admin/albums/'.$album->id.'/block', array_filter([
            'facts' => $facts,
            'basis' => trim($facts) === '' ? '' : 'sąlygų skyrius „Kas negalima“.',
            'report_id' => $reportId,
            'code' => $this->code(),
        ], fn (?string $value): bool => $value !== null));
    }

    private function code(): string
    {
        return TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp());
    }
}
