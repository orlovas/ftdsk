<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\Plan;
use App\Jobs\SendPlanNotice;
use App\Jobs\SendRawEraseNotice;
use App\Mail\PlanEnding;
use App\Mail\RawErasing;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\AlbumBlocker;
use App\Services\AlbumTrash;
use App\Services\PlanExpirer;
use App\Services\RawTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Admin\CreatesAdmins;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * RAW po ftdsk+ pabaigos (D-354, Q-103): saugomi 90 dienų, prieš tai laiškai, paskui trina TrashPurger.
 */
class RawEraseTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-06-15 12:00:00');
        config(['ftdsk.trash.purge_enabled' => true, 'ftdsk.raw.expiry_purge_enabled' => true, 'ftdsk.archive.host' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_leaving_plus_sets_the_date_and_coming_back_removes_it(): void
    {
        $account = $this->account(['plan_until' => Carbon::now()->subMinute()]);

        app(PlanExpirer::class)->expire();

        $this->assertSame('2027-09-13 12:00:00', $account->refresh()->raw_erase_after?->format('Y-m-d H:i:s'));

        $account->plan = Plan::Plus;
        $account->plan_until = Carbon::now()->addYear();
        $account->save();

        $this->assertNull($account->refresh()->raw_erase_after);
    }

    public function test_raw_files_are_erased_only_after_the_date(): void
    {
        $left = $this->account();
        $album = $this->album($left);
        $live = $this->ready($album);
        $trashed = $this->ready($album);
        app(RawTransitions::class)->delete($album, [$trashed->id]);
        $blockedAlbum = $this->album($left);
        $blocked = $this->ready($blockedAlbum);
        $blockedAlbum->forceFill(['blocked_at' => now()])->save();
        $staying = $this->ready($this->album($this->account()));
        $this->leave($left);

        $this->travel(89)->days();
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertNull($live->refresh()->purged_at);
        $this->assertArrayHasKey($live->original_key, $this->originals->objects);

        $this->travel(2)->days();
        $this->artisan('ftdsk:purge-trash --dry-run')->expectsOutputToContain('RAW files: 1')->assertSuccessful();
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertNotNull($live->refresh()->purged_at);
        $this->assertNotNull($live->deleted_at);
        $this->assertArrayNotHasKey($live->original_key, $this->originals->objects);
        $this->assertArrayHasKey($blocked->original_key, $this->originals->objects);
        $this->assertArrayHasKey($staying->original_key, $this->originals->objects);
        $this->assertNull($blocked->refresh()->deleted_at);
        $this->assertNull($staying->refresh()->deleted_at);
    }

    public function test_an_account_that_is_plus_again_keeps_its_raw_even_with_a_stale_date(): void
    {
        $account = $this->account();
        $raw = $this->ready($this->album($account));
        // Data, likusi nuo ankstesnio karto: tarifas sprendžia, ne vien ji.
        Account::query()->whereKey($account->id)->toBase()->update(['raw_erase_after' => now()->subDay()]);

        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
        $this->assertNull($raw->refresh()->deleted_at);
    }

    public function test_a_file_deleted_shortly_before_the_date_keeps_its_14_days(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $this->travel(89)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);

        $this->travel(2)->days();
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);

        $this->travel(13)->days();
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->assertArrayNotHasKey($raw->original_key, $this->originals->objects);
    }

    public function test_a_file_restored_after_the_date_is_not_erased_the_same_night(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $this->travel(85)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        $this->travel(10)->days();

        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
        $this->assertSame(now()->addDays(14)->format('Y-m-d'), $account->refresh()->raw_erase_after?->format('Y-m-d'));
    }

    public function test_deleting_and_restoring_again_and_again_moves_the_date_by_28_days_at_most(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $cycled = $this->ready($album);
        $kept = $this->ready($album);
        $this->leave($account);
        $this->assertNull($account->refresh()->raw_erase_limit);
        $limit = Carbon::now()->addDays(90 + 28);
        $this->travel(80)->days();

        for ($round = 0; $round < 4; $round++) {
            app(RawTransitions::class)->delete($album, [$cycled->id]);
            $this->travel(9)->days();
            $this->assertSame(1, app(RawTransitions::class)->restore($album, [$cycled->id]), 'round '.$round);
            $this->assertTrue($account->refresh()->raw_erase_after?->lessThanOrEqualTo($limit));
        }

        $this->assertEquals($limit, $account->raw_erase_after);
        $this->assertEquals($limit, $account->raw_erase_limit);

        // Diena prieš ribą dar laikomi, po jos – ištrinami, nors failas ką tik buvo atkurtas.
        $this->travelTo($limit->copy()->subDay());
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->assertArrayHasKey($kept->original_key, $this->originals->objects);

        $this->travelTo($limit->copy()->addMinute());
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->assertSame([], $this->originals->objects);
    }

    public function test_a_file_deleted_and_restored_on_the_last_possible_days_still_gets_its_14_days(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $this->travel(89)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        $this->travel(13)->days();

        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));

        $this->assertEquals(now()->addDays(14), $account->refresh()->raw_erase_after);
    }

    public function test_past_the_limit_nothing_is_restored_only_to_be_erased_the_same_night(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $this->travel(89)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        $this->travel(5)->days();
        app(RawTransitions::class)->restore($album, [$raw->id]);
        $this->travel(13)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        $this->travel(12)->days();
        $deletedAt = $raw->refresh()->deleted_at;

        $this->assertSame(0, app(RawTransitions::class)->restore($album, [$raw->id]));
        $this->assertEquals($deletedAt, $raw->refresh()->deleted_at);

        // Kol pagal datą niekas netrinama, nėra ir priežasties atsisakyti.
        config(['ftdsk.raw.expiry_purge_enabled' => false]);
        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));
    }

    public function test_a_file_comes_back_only_if_a_day_is_left_to_download_it(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        app(RawTransitions::class)->delete($album, [$raw->id]);
        $erase = fn (Carbon $at) => Account::query()->whereKey($account->id)->toBase()->update(['raw_erase_after' => $at, 'raw_erase_limit' => $at]);

        $erase(now()->addHours(23));
        $this->assertSame(0, app(RawTransitions::class)->restore($album, [$raw->id]));

        // Bet kuris iš dviejų jungiklių išjungtas – pagal datą niekas nedingsta.
        config(['ftdsk.trash.purge_enabled' => false]);
        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));
        config(['ftdsk.trash.purge_enabled' => true]);
        app(RawTransitions::class)->delete($album, [$raw->id]);

        $erase(now()->addHours(25));
        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));
    }

    public function test_a_plus_account_restores_raw_even_with_a_stale_date(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        app(RawTransitions::class)->delete($album, [$raw->id]);
        Account::query()->whereKey($account->id)->toBase()->update(['raw_erase_after' => now()->subDay(), 'raw_erase_limit' => now()->subDay()]);

        $this->assertSame(1, app(RawTransitions::class)->restore($album, [$raw->id]));
    }

    public function test_a_gallery_restored_past_the_limit_comes_back_without_its_raw(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        app(AlbumTrash::class)->trash($album);
        Account::query()->whereKey($account->id)->toBase()->update(['raw_erase_after' => now()->subDay(), 'raw_erase_limit' => now()->subDay()]);

        $this->assertTrue(app(AlbumTrash::class)->restore($album->refresh()));

        $this->assertNull($album->refresh()->trashed_at);
        $this->assertNotNull($raw->refresh()->deleted_at);
    }

    public function test_two_galleries_share_one_limit(): void
    {
        $account = $this->account();
        $albums = [$this->album($account), $this->album($account)];
        $files = array_map(fn (Album $album) => $this->ready($album), $albums);
        $this->leave($account);
        $limit = Carbon::now()->addDays(90 + 28);
        $this->travel(80)->days();

        for ($round = 0; $round < 4; $round++) {
            app(RawTransitions::class)->delete($albums[$round % 2], [$files[$round % 2]->id]);
            $this->travel(9)->days();
            $this->assertSame(1, app(RawTransitions::class)->restore($albums[$round % 2], [$files[$round % 2]->id]), 'round '.$round);
        }

        $this->assertEquals($limit, $account->refresh()->raw_erase_after);
    }

    public function test_the_limit_column_can_be_rolled_back_and_added_again(): void
    {
        $migration = require database_path('migrations/2026_12_25_000000_add_raw_erase_limit_to_accounts.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('accounts', 'raw_erase_limit'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('accounts', 'raw_erase_limit'));
    }

    public function test_a_restore_long_before_the_date_changes_nothing_and_a_new_plan_forgets_the_limit(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $date = $account->refresh()->raw_erase_after;
        app(RawTransitions::class)->delete($album, [$raw->id]);
        app(RawTransitions::class)->restore($album, [$raw->id]);
        $this->assertEquals($date, $account->refresh()->raw_erase_after);
        $this->assertNull($account->raw_erase_limit);

        $this->travel(89)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        app(RawTransitions::class)->restore($album, [$raw->id]);
        $this->assertNotNull($account->refresh()->raw_erase_limit);

        $account->plan = Plan::Plus;
        $account->save();
        $this->assertNull($account->refresh()->raw_erase_limit);
    }

    public function test_an_unblocked_gallery_moves_the_limit_too(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $this->leave($account);
        $this->travel(89)->days();
        app(RawTransitions::class)->delete($album, [$raw->id]);
        app(RawTransitions::class)->restore($album, [$raw->id]);
        $album->forceFill(['blocked_at' => now()])->save();
        $this->travel(60)->days();

        app(AlbumBlocker::class)->unblock(Request::create('/'), $this->createAdmin(), $album);

        $this->assertEquals(now()->addDays(31), $account->refresh()->raw_erase_after);
        $this->assertNull($account->raw_erase_limit);
    }

    public function test_an_unblocked_gallery_gets_a_month_before_its_raw_goes(): void
    {
        $account = $this->account();
        $album = $this->album($account);
        $raw = $this->ready($album);
        $album->forceFill(['blocked_at' => now()])->save();
        $this->leave($account);
        $this->travel(120)->days();

        $this->assertTrue(app(AlbumBlocker::class)->unblock(Request::create('/'), $this->createAdmin(), $album));
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
        $this->assertSame(now()->addDays(31)->format('Y-m-d'), $account->refresh()->raw_erase_after?->format('Y-m-d'));
    }

    public function test_a_plan_that_returned_in_the_meantime_is_checked_again_under_the_lock(): void
    {
        $account = $this->account();
        $raw = $this->ready($this->album($account));
        $this->leave($account);
        $this->travel(91)->days();
        $account->plan = Plan::Plus;
        $account->save();

        $erased = app(RawTransitions::class)->eraseExpired($raw, fn () => $this->fail('Trinti negalima.'));

        $this->assertFalse($erased);
        $this->assertNull($raw->refresh()->deleted_at);
    }

    public function test_a_store_that_fails_leaves_the_file_for_the_next_run(): void
    {
        $account = $this->account();
        $raw = $this->ready($this->album($account));
        $this->leave($account);
        $this->travel(91)->days();
        $this->originals->down = true;

        $this->artisan('ftdsk:purge-trash')->assertFailed();
        $this->assertNull($raw->refresh()->deleted_at);
        $this->assertNull($raw->purged_at);

        $this->originals->down = false;
        $this->artisan('ftdsk:purge-trash')->assertSuccessful();
        $this->assertNotNull($raw->refresh()->purged_at);
    }

    public function test_without_its_own_switch_nothing_is_erased_by_date(): void
    {
        config(['ftdsk.raw.expiry_purge_enabled' => false]);
        $account = $this->account();
        $raw = $this->ready($this->album($account));
        $this->leave($account);
        $this->travel(91)->days();

        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
    }

    public function test_the_switch_stops_this_erasing_too(): void
    {
        $account = $this->account();
        $raw = $this->ready($this->album($account));
        $this->leave($account);
        $this->travel(91)->days();
        config(['ftdsk.trash.purge_enabled' => false]);

        $this->artisan('ftdsk:purge-trash')->assertSuccessful();

        $this->assertArrayHasKey($raw->original_key, $this->originals->objects);
    }

    public function test_warnings_go_out_30_and_7_days_before_with_the_gallery_names(): void
    {
        Queue::fake();
        Mail::fake();
        $account = $this->account();
        $album = $this->album($account, 'Jonas & Ona');
        $this->ready($album);
        $empty = $this->account();
        $this->album($empty);
        $this->leave($account);
        $this->leave($empty);

        foreach ([59, 60, 61, 83] as $day) {
            Carbon::setTestNow(Carbon::parse('2027-06-15 12:00:00')->addDays($day));
            app(PlanExpirer::class)->notify();
            app(PlanExpirer::class)->notify();
        }

        // Tik paskyrai, kuri turi RAW: po vieną prieš 30 ir 7 dienas.
        Queue::assertPushed(SendRawEraseNotice::class, 2);
        Queue::assertNotPushed(SendRawEraseNotice::class, fn (SendRawEraseNotice $job): bool => $job->accountId !== $account->id);

        Carbon::setTestNow(Carbon::parse('2027-06-15 12:00:00')->addDays(60));
        (new SendRawEraseNotice($account->id, 30))->handle();
        (new SendRawEraseNotice($empty->id, 30))->handle();

        Mail::assertSent(RawErasing::class, 1);
        Mail::assertSent(RawErasing::class, function (RawErasing $mail) use ($account): bool {
            $text = $mail->render();

            return $mail->hasTo($account->email) && $mail->date === '2027-09-13' && str_contains($text, 'Jonas & Ona');
        });
    }

    public function test_an_account_without_an_email_is_reported_to_the_operator_once(): void
    {
        Queue::fake();
        $channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $channel);
        $account = $this->account(['email' => null]);
        $this->ready($this->album($account));
        $this->leave($account);

        Carbon::setTestNow(Carbon::parse('2027-06-15 12:00:00')->addDays(60));
        app(PlanExpirer::class)->notify();
        app(PlanExpirer::class)->notify();

        Queue::assertNotPushed(SendRawEraseNotice::class);
        $this->assertSame(['ftdsk: RAW files will be erased in 30 days, but these accounts have no email address: '.$account->id.'.'], $channel->messages);

        // Adresas pridėtas tą pačią dieną – laiškas dar išeina.
        $account->forceFill(['email' => 'veliau@example.test'])->save();
        app(PlanExpirer::class)->notify();

        Queue::assertPushed(SendRawEraseNotice::class, 1);
    }

    public function test_no_warning_after_coming_back(): void
    {
        Mail::fake();
        $account = $this->account();
        $this->ready($this->album($account));
        $this->leave($account);
        $account->plan = Plan::Plus;
        $account->save();

        (new SendRawEraseNotice($account->id, 7))->handle();

        Mail::assertNothingSent();
    }

    public function test_the_plus_ending_mail_lists_galleries_with_raw(): void
    {
        Mail::fake();
        $account = $this->account(['plan_until' => Carbon::now()->addDays(7)]);
        $this->ready($this->album($account, 'Su RAW'));
        $this->album($account, 'Be RAW');

        (new SendPlanNotice($account->id, 7))->handle();

        Mail::assertSent(PlanEnding::class, function (PlanEnding $mail): bool {
            $text = $mail->render();

            return $mail->rawAlbums === ['Su RAW'] && str_contains($text, 'Su RAW') && str_contains($text, '90');
        });
    }

    public function test_the_raw_page_says_when_the_files_will_be_erased(): void
    {
        $device = $this->signIn(Plan::Plus);
        $account = $this->accountOf($device);
        $album = $this->album($account);
        $this->ready($album);
        $this->leave($account);

        $this->asDevice($device)->get(route('app.albums.raw', $album))->assertOk()->assertSee('2027-09-13');
    }

    /** @param  array<string, mixed>  $attributes */
    private function account(array $attributes = []): Account
    {
        $account = new Account(['plan' => Plan::Plus]);
        $account->forceFill($attributes + [
            'slug' => 'raw-'.Str::lower(Str::random(8)),
            'email' => Str::lower(Str::random(8)).'@example.test',
            'bytes_originals' => 0,
        ])->save();

        return $account;
    }

    private function leave(Account $account): void
    {
        $account->plan = Plan::Free;
        $account->save();
    }

    private function album(Account $account, string $title = 'RAW'): Album
    {
        return Album::query()->create(['account_id' => $account->id, 'slug' => 'a-'.Str::lower(Str::random(8)), 'title' => $title])->refresh();
    }

    private function ready(Album $album): RawFile
    {
        $transitions = app(RawTransitions::class);
        $raw = $transitions->startUpload($album, Str::random(6).'.cr3', self::MB, now()->addHour());
        $this->originals->put($raw->original_key, self::MB);

        return $transitions->confirmUpload($raw);
    }
}
