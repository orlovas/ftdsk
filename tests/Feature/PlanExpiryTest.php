<?php

namespace Tests\Feature;

use App\Admin\InviteTable;
use App\Alerts\AlertChannel;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Jobs\SendPlanNotice;
use App\Mail\PlanEnding;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Invite;
use App\Services\InviteIssuer;
use App\Services\PlanExpirer;
use App\Services\Quota;
use App\Support\Limits;
use App\Support\Locales;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * LIM2 (D-327, D-328): ftdsk+ turi pabaigą – iš pakvietimo į paskyrą, pasibaigus – Free ribos naujiems failams, laiškai prieš pabaigą.
 */
class PlanExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-06-15 12:00:00');
        // TestCase ilgina numatytąją pabaigą iki 2099; čia tikrinama tikroji reikšmė.
        config(['ftdsk.plan.default_until' => '2028-03-31']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------ pakvietimas → paskyra

    public function test_a_plus_invite_gets_the_default_end_a_free_one_none_and_an_explicit_date_wins(): void
    {
        $issuer = app(InviteIssuer::class);

        $plus = $issuer->issue(Plan::Plus)['invite'];
        $free = $issuer->issue(Plan::Free)['invite'];
        $custom = $issuer->issue(Plan::Plus, null, null, Carbon::parse('2030-01-31')->endOfDay())['invite'];

        $freeWithDate = $issuer->issue(Plan::Free, null, null, Carbon::parse('2030-01-31')->endOfDay())['invite'];

        $this->assertSame('2028-03-31 23:59:59', $plus->refresh()->plan_until?->format('Y-m-d H:i:s'));
        $this->assertNull($free->refresh()->plan_until);
        $this->assertNull($freeWithDate->refresh()->plan_until, 'Free pakvietimas pabaigos neturi.');
        $this->assertSame('2030-01-31', $custom->refresh()->plan_until?->format('Y-m-d'));
    }

    public function test_activating_the_invite_moves_the_end_to_the_account_and_never_overwrites_an_existing_one(): void
    {
        $issuer = app(InviteIssuer::class);

        $device = $this->activateInvite($issuer->issue(Plan::Plus)['token']);
        $this->assertSame('2028-03-31', $this->accountOf($device)->plan_until?->format('Y-m-d'));

        // Adreso paskyra sukuriama išduodant, bet pabaiga pereina tik aktyvavus (D-328).
        $issued = $issuer->issue(Plan::Plus, null, 'jonas');
        $account = Account::query()->where('slug', 'jonas')->sole();
        $this->assertNull($account->plan_until);
        $account->forceFill(['plan_until' => Carbon::parse('2029-01-01')])->save();

        $this->activateInvite($issued['token']);

        $this->assertSame('2029-01-01', $account->refresh()->plan_until?->format('Y-m-d'), 'Jau turima pabaiga nekeičiama.');
    }

    public function test_a_later_device_of_the_same_invite_does_not_bring_back_a_removed_end(): void
    {
        $issued = app(InviteIssuer::class)->issue(Plan::Plus);

        $device = $this->activateInvite($issued['token']);
        $account = $this->accountOf($device);
        $account->forceFill(['plan_until' => null])->save();

        $this->activateInvite($issued['token']);

        $this->assertNull($account->refresh()->plan_until);
    }

    public function test_the_invite_command_accepts_an_end_date_and_refuses_a_bad_one(): void
    {
        $this->artisan('ftdsk:invite', ['--plan' => 'plus', '--until' => '2031-05-01'])->assertSuccessful();
        $this->assertSame('2031-05-01', Invite::query()->sole()->plan_until?->format('Y-m-d'));

        $this->artisan('ftdsk:invite', ['--plan' => 'plus', '--until' => '2020-01-01'])->assertFailed();
        $this->artisan('ftdsk:invite', ['--plan' => 'plus', '--until' => 'rytoj'])->assertFailed();
        $this->artisan('ftdsk:invite', ['--plan' => 'plus', '--until' => '2031-02-31'])->assertFailed();
        $this->assertSame(1, Invite::query()->count());

        // Šiandien dar galima: pabaiga – dienos gale.
        $this->artisan('ftdsk:invite', ['--plan' => 'plus', '--until' => '2027-06-15'])->assertSuccessful();
        $this->assertSame(2, Invite::query()->count());
    }

    // ------------------------------------------------------------ pasibaigimas

    public function test_an_ended_plus_has_free_limits_at_once_even_before_the_command_runs(): void
    {
        $ended = $this->plus('baigesi', Carbon::now()->subSecond());
        $running = $this->plus('galioja', Carbon::now()->addDay());
        $endless = $this->plus('be-galo', null);

        $this->assertSame(Plan::Free, $ended->effectivePlan());
        $this->assertNotNull(Limits::for($ended)->quotaBytes());
        $this->assertNull(Limits::for($running)->quotaBytes());
        $this->assertNull(Limits::for($endless)->quotaBytes());
    }

    public function test_the_command_moves_only_ended_plus_accounts_to_free_and_logs_each_once(): void
    {
        $ended = $this->plus('baigesi', Carbon::now()->subDay());
        $running = $this->plus('galioja', Carbon::now()->addDays(40));
        $endless = $this->plus('be-galo', null);
        $free = $this->free('nemokamas', Carbon::now()->subDay());

        $this->artisan('ftdsk:expire-plans')->expectsOutput('expired: 1, notices queued: 0')->assertSuccessful();

        $this->assertSame(Plan::Free, $ended->refresh()->plan);
        $this->assertSame(Plan::Plus, $running->refresh()->plan);
        $this->assertSame(Plan::Plus, $endless->refresh()->plan);
        $this->assertSame(Plan::Free, $free->refresh()->plan);

        $entry = ActionLogEntry::query()->where('action', LoggedAction::PlanExpired->value)->sole();
        $this->assertSame($ended->id, $entry->target_id);

        $this->artisan('ftdsk:expire-plans')->expectsOutput('expired: 0, notices queued: 0');
        $this->assertSame(1, ActionLogEntry::query()->where('action', LoggedAction::PlanExpired->value)->count());
    }

    public function test_after_the_end_new_files_follow_the_free_limit_but_nothing_is_taken_away(): void
    {
        config(['ftdsk.quota.free_bytes' => 100, 'ftdsk.quota.free_tolerance_bytes' => 10]);
        $account = $this->plus('baigesi', Carbon::now()->addDay());
        $account->forceFill(['bytes_originals' => 500])->save();
        $quota = new Quota;

        $quota->assertFits($account, 1_000_000);

        Carbon::setTestNow('2027-06-17 12:00:00');
        $this->assertSame(1, app(PlanExpirer::class)->expire());
        $this->assertSame(Plan::Free, $account->refresh()->plan);

        $this->assertSame(500, $account->refresh()->bytes_originals, 'Apimtis nemažinama.');
        $this->expectException(QuotaExceeded::class);
        $quota->assertFits($account, 1);
    }

    public function test_a_limit_agreed_by_hand_stays_after_the_end(): void
    {
        $account = $this->plus('sutarta', Carbon::now()->subDay());
        $account->forceFill(['quota_bytes' => 777])->save();

        $this->assertSame(777, Limits::for($account)->quotaBytes());
    }

    // ------------------------------------------------------------ pratęsimas, kurio Stripe dar nenuskaičiavo

    #[TestWith(['active'])]
    #[TestWith(['trialing'])]
    public function test_a_paying_account_keeps_plus_while_stripe_has_not_charged_the_renewal_yet(string $status): void
    {
        $account = $this->renewing('pratesiama', Carbon::now()->subHour(), $status);

        $this->assertTrue($account->awaitsRenewal());
        $this->assertSame(Plan::Plus, $account->effectivePlan());
        $this->assertNull(Limits::for($account)->quotaBytes(), 'Įkėlimas neturi atsitrenkti į 15 GB.');
        $this->assertSame(config('ftdsk.device.max_per_account_plus'), Limits::for($account)->maxDevices(), 'Prisijungimas neturi atjungti kitų įrenginių.');
        $this->assertGreaterThan(0, Limits::for($account)->rawQuotaBytes());

        $this->assertSame(0, app(PlanExpirer::class)->expire());
        $this->assertSame(Plan::Plus, $account->refresh()->plan);
        $this->assertNull($account->raw_erase_after);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::PlanExpired->value)->count());
    }

    public function test_the_wait_for_the_renewal_charge_ends_after_the_grace_hours(): void
    {
        $this->assertSame(6, config('ftdsk.billing.renewal_grace_hours'));
        $inside = $this->renewing('dar-laukia', Carbon::now()->subHours(6)->addSecond());
        $over = $this->renewing('nebelaukia', Carbon::now()->subHours(6));

        $this->assertSame(Plan::Plus, $inside->effectivePlan());
        $this->assertSame(Plan::Free, $over->effectivePlan());
        $this->assertSame(1, app(PlanExpirer::class)->expire());
        $this->assertSame(Plan::Plus, $inside->refresh()->plan);
        $this->assertSame(Plan::Free, $over->refresh()->plan);
    }

    public function test_renewing_accounts_moved_to_free_after_the_wait_get_no_end_notice_but_the_operator_is_told(): void
    {
        $first = $this->renewing('be-vebhuko', Carbon::now()->subHours(7));
        $second = $this->renewing('irgi-be-vebhuko', Carbon::now()->subHours(8));
        $this->plus('baigesi-iprastai', Carbon::now()->subHours(7))->forceFill(['email' => null])->save();

        $this->assertSame(3, app(PlanExpirer::class)->expire());
        $this->assertSame(0, app(PlanExpirer::class)->expire());

        $this->assertSame(Plan::Free, $first->refresh()->plan);
        Queue::assertNothingPushed();
        $messages = $this->alerts()->messages;
        $this->assertCount(1, $messages);
        $this->assertStringContainsString($first->id.', '.$second->id.'. Check the webhooks.', $messages[0]);
    }

    public function test_an_ordinary_end_is_not_reported_as_a_missing_payment(): void
    {
        $this->plus('baigesi', Carbon::now()->subHours(7));

        $this->assertSame(1, app(PlanExpirer::class)->expire());

        $this->assertSame([], $this->alerts()->messages);
    }

    public function test_the_operator_is_told_even_when_a_later_account_breaks_the_run(): void
    {
        $moved = $this->renewing('perkelta', Carbon::now()->subHours(7));
        $broken = $this->renewing('sugedusi', Carbon::now()->subHours(7));
        Account::updating(function (Account $account) use ($broken): void {
            if ($account->id === $broken->id) {
                throw new RuntimeException('Neišsaugota.');
            }
        });

        try {
            app(PlanExpirer::class)->expire();
            $this->fail('Klaida neturi būti nutylėta.');
        } catch (RuntimeException) {
            $this->assertSame(Plan::Plus, $broken->refresh()->plan);
        }

        $this->assertCount(1, $this->alerts()->messages);
        $this->assertStringContainsString($moved->id, $this->alerts()->messages[0]);
        $this->assertStringNotContainsString($broken->id, $this->alerts()->messages[0]);
    }

    public function test_an_undelivered_alert_does_not_undo_the_move(): void
    {
        $this->alerts()->down = true;
        $account = $this->renewing('be-vebhuko', Carbon::now()->subHours(7));

        $this->assertSame(1, app(PlanExpirer::class)->expire());

        $this->assertSame(Plan::Free, $account->refresh()->plan);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[TestWith([['stripe_subscription_id' => null]])]
    #[TestWith([['subscription_cancel_at' => '2027-06-15 11:00:00']])]
    #[TestWith([['subscription_status' => 'past_due']])]
    #[TestWith([['subscription_status' => null]])]
    public function test_only_a_live_uncancelled_subscription_waits_for_the_renewal(array $change): void
    {
        $account = $this->renewing('nepratesiama', Carbon::now()->subHour());
        $account->forceFill($change)->save();

        $this->assertFalse($account->refresh()->awaitsRenewal());
        $this->assertSame(Plan::Free, $account->effectivePlan());
        $this->assertSame(1, app(PlanExpirer::class)->expire());
    }

    public function test_nothing_is_awaited_before_the_end_or_without_one(): void
    {
        $this->assertFalse($this->renewing('dar-galioja', Carbon::now()->addHour())->awaitsRenewal());
        $this->assertFalse($this->renewing('be-pabaigos', null)->awaitsRenewal());
    }

    public function test_the_admin_invite_list_sees_a_waiting_account_as_plus(): void
    {
        $account = $this->renewing('sarase', Carbon::now()->subHour());
        $invite = app(InviteIssuer::class)->issue(Plan::Plus)['invite'];
        $invite->account()->associate($account);
        $invite->save();

        $row = InviteTable::query()->findOrFail($invite->id);

        $this->assertSame(Plan::Plus, $row->account?->effectivePlan());
    }

    // ------------------------------------------------------------ laiškai

    public function test_notices_are_queued_for_thirty_and_seven_days_before_the_end_and_only_once(): void
    {
        Queue::fake();
        $d30 = $this->plus('trisdesimt', Carbon::now()->addDays(30));
        $d7 = $this->plus('septynios', Carbon::now()->addDays(7));
        $this->plus('viena', Carbon::now()->addDays(1));
        $this->plus('dvidesimt-devynios', Carbon::now()->addDays(29));
        $this->plus('be-galo', null);
        $noEmail = $this->plus('be-pasto', Carbon::now()->addDays(7));
        $noEmail->forceFill(['email' => null])->save();
        $this->free('nemokamas', Carbon::now()->addDays(7));

        // D-456: likus 30 ir 7 dienoms; „likus 1 dienai“ nebėra – vietoj jo laiškas pabaigos dieną.
        $this->assertSame(2, app(PlanExpirer::class)->notify());
        $this->assertSame(0, app(PlanExpirer::class)->notify(), 'Antras paleidimas tą pačią dieną nieko nesiunčia.');

        Queue::assertPushed(SendPlanNotice::class, 2);
        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job) => $job->accountId === $d30->id && $job->days === 30);
        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job) => $job->accountId === $d7->id && $job->days === 7);
    }

    public function test_the_end_notice_goes_out_once_when_the_plan_moves_to_free_and_leads_to_the_purchase(): void
    {
        Mail::fake();
        config(['ftdsk.billing.enabled' => true]);
        $ended = $this->plus('baigesi-siandien', Carbon::now()->subHour());
        $noEmail = $this->plus('be-pasto-baigesi', Carbon::now()->subHour());
        $noEmail->forceFill(['email' => null])->save();

        $this->assertSame(2, app(PlanExpirer::class)->expire());
        $this->assertSame(0, app(PlanExpirer::class)->expire());

        Queue::assertPushed(SendPlanNotice::class, 1);
        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job): bool => $job->accountId === $ended->id && $job->days === 0);

        (new SendPlanNotice($ended->id, 0))->handle();

        Mail::assertSent(PlanEnding::class, 1);
        Mail::assertSent(PlanEnding::class, function (PlanEnding $mail) use ($ended): bool {
            return $mail->hasTo((string) $ended->email) && $mail->days === 0 && $mail->billingUrl === route('app.billing')
                && $mail->envelope()->subject === __('plan.mail.subject_ended');
        });
    }

    public function test_a_renewing_subscription_gets_no_end_notice_when_the_payment_webhook_is_late(): void
    {
        Mail::fake();
        $renewing = $this->plus('pratesiama', Carbon::now()->subHour());
        $renewing->forceFill(['stripe_subscription_id' => 'sub_test', 'subscription_status' => 'active', 'subscription_cancel_at' => null])->save();

        app(PlanExpirer::class)->expire();

        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_without_the_purchase_the_letters_name_the_contact_address(): void
    {
        Mail::fake();
        config(['ftdsk.billing.enabled' => false]);
        $account = $this->plus('baigesi-be-pirkimo', Carbon::now()->subHour());

        app(PlanExpirer::class)->expire();

        Queue::assertPushed(SendPlanNotice::class, fn (SendPlanNotice $job): bool => $job->accountId === $account->id && $job->days === 0);

        (new SendPlanNotice($account->id, 0))->handle();

        Mail::assertSent(PlanEnding::class, fn (PlanEnding $mail): bool => $mail->billingUrl === null && $mail->contactEmail !== null);
    }

    public function test_the_end_notice_is_not_sent_when_the_plan_came_back_meanwhile(): void
    {
        Mail::fake();
        $account = $this->plus('grizo', Carbon::now()->addMonth());

        (new SendPlanNotice($account->id, 0))->handle();

        Mail::assertNothingSent();
    }

    public function test_the_job_carries_only_ids_and_the_mail_goes_to_the_saved_address(): void
    {
        Mail::fake();
        $account = $this->plus('baigsis', Carbon::parse('2027-07-15 23:59:59'));

        $job = new SendPlanNotice($account->id, 30);
        $this->assertStringNotContainsString('example.com', serialize($job), 'Eilėje – tik id ir dienos, ne adresas.');

        $job->handle();

        Mail::assertSent(PlanEnding::class, function (PlanEnding $mail) use ($account): bool {
            return $mail->hasTo((string) $account->email)
                && $mail->days === 30
                && $mail->date === '2027-07-15';
        });
    }

    public function test_the_notice_goes_out_in_the_account_language(): void
    {
        Mail::fake();
        $other = Locales::other(Locales::default());
        $account = $this->plus('kalba', Carbon::now()->addDays(7));

        (new SendPlanNotice($account->id, 7))->handle();
        Mail::assertSent(PlanEnding::class, fn (PlanEnding $mail): bool => $mail->locale === null);

        $account->forceFill(['locale' => $other])->save();
        (new SendPlanNotice($account->id, 7))->handle();
        Mail::assertSent(PlanEnding::class, fn (PlanEnding $mail): bool => $mail->locale === $other);
    }

    public function test_no_mail_when_the_account_is_no_longer_plus_has_ended_or_is_gone(): void
    {
        Mail::fake();
        $free = $this->free('nemokamas', Carbon::now()->addDays(7));
        $ended = $this->plus('baigesi', Carbon::now()->subDay());

        (new SendPlanNotice($free->id, 7))->handle();
        (new SendPlanNotice($ended->id, 7))->handle();
        (new SendPlanNotice('01HZZZZZZZZZZZZZZZZZZZZZZZ', 7))->handle();

        Mail::assertNothingSent();
    }

    public function test_the_mail_text_names_the_date_the_free_limits_and_the_contact(): void
    {
        $mail = new PlanEnding(7, '2028-03-31', '15 GB', 25, 'hello@example.com');

        $mail->assertSeeInText('2028-03-31');
        $mail->assertSeeInText('15 GB');
        $mail->assertSeeInText('25 MB');
        $mail->assertSeeInText('hello@example.com');

        $withoutContact = new PlanEnding(1, '2028-03-31', '15 GB', 25, null);
        $withoutContact->assertDontSeeInText('@');
    }

    public function test_the_command_runs_nightly(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ftdsk:expire-plans'));

        $this->assertNotNull($event);
        $this->assertSame('40 3 * * *', $event->expression);
    }

    private function alerts(): FakeAlertChannel
    {
        $channel = $this->app->make(AlertChannel::class);
        $this->assertInstanceOf(FakeAlertChannel::class, $channel);

        return $channel;
    }

    private function renewing(string $slug, ?Carbon $until, string $status = 'active'): Account
    {
        $account = $this->plus($slug, $until);
        $account->forceFill(['stripe_subscription_id' => 'sub_'.$slug, 'subscription_status' => $status, 'subscription_cancel_at' => null])->save();

        return $account;
    }

    private function plus(string $slug, ?Carbon $until): Account
    {
        return $this->account($slug, Plan::Plus, $until);
    }

    private function free(string $slug, ?Carbon $until): Account
    {
        return $this->account($slug, Plan::Free, $until);
    }

    private function account(string $slug, Plan $plan, ?Carbon $until): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->slug = $slug;
        $account->email = $slug.'@example.com';
        $account->plan_until = $until;
        $account->save();

        return $account;
    }
}
