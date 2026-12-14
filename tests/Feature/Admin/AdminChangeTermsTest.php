<?php

namespace Tests\Feature\Admin;

use App\Admin\AccountTerms;
use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Support\Limits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * LIM3 (D-326): owner su šviežiu kodu keičia paskyros tarifą, jo pabaigą ir sutartas ribas. Keičiami tik pakeisti
 * laukai; žurnale – naujos reikšmės be pastabos teksto; perspėjime – tik id; netinkama reikšmė nieko nekeičia.
 */
class AdminChangeTermsTest extends TestCase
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
    }

    public function test_the_owner_changes_the_terms_and_limits_follow_exactly(): void
    {
        $account = $this->account('jonas');
        $admin = $this->signInAs(AdminRole::Owner);
        $until = now()->addYear()->format('Y-m-d');

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee(route('admin.accounts.terms', ['id' => $account->id]), false);

        $this->submit($account, [
            'plan' => 'plus',
            'plan_until' => $until,
            'quota_gb' => '20.5',
            'max_file_mb' => '100',
            'max_devices' => '5',
            'limits_note' => 'Sutarta su Jonu, slaptas tekstas',
        ])->assertRedirect('/admin/accounts/'.$account->id)->assertSessionHas('admin_terms_changed');

        $account->refresh();
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertSame($until.' 23:59:59', $account->plan_until?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame((int) (20.5 * 1024 ** 3), $account->quota_bytes);
        $this->assertSame(100 * 1024 ** 2, $account->max_file_bytes);
        $this->assertSame(5, $account->max_devices);

        $limits = Limits::for($account);
        $this->assertSame($account->quota_bytes, $limits->quotaBytes());
        $this->assertSame(100 * 1024 ** 2, $limits->maxFileBytes());
        $this->assertSame(5, $limits->maxDevices());

        $entry = ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame($account->id, $entry->target_id);
        $this->assertSame([
            'plan_until' => $until,
            'plan' => 'plus',
            'quota_bytes' => (int) (20.5 * 1024 ** 3),
            'max_file_bytes' => 100 * 1024 ** 2,
            'max_devices' => 5,
            'note_changed' => true,
        ], $entry->meta);
        $this->assertStringNotContainsString('slaptas', (string) json_encode($entry->meta));

        $this->assertSame('ftdsk admin: change_terms by admin '.$admin->id.', account '.$account->id.'.', $this->channel->messages[count($this->channel->messages) - 1]);

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee('value="'.$until.'"', false)->assertSee('value="20.5"', false);
    }

    public function test_support_cannot_change_the_terms_and_does_not_see_the_form(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Support);

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertDontSee(route('admin.accounts.terms', ['id' => $account->id]), false);
        $this->submit($account, ['quota_gb' => '30'])->assertForbidden();

        $this->assertNull($account->refresh()->quota_bytes);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->count());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function badInputs(): array
    {
        $zipMb = intdiv(7 * 512 * 1024 * 1024, 1024 ** 2);

        return [
            'zero quota' => [['quota_gb' => '0'], 'quota_gb'],
            'three decimals' => [['quota_gb' => '1.234'], 'quota_gb'],
            'not a number' => [['quota_gb' => 'daug'], 'quota_gb'],
            'zero file' => [['max_file_mb' => '0'], 'max_file_mb'],
            'file as big as a zip part' => [['max_file_mb' => (string) $zipMb], 'max_file_mb'],
            'zero devices' => [['max_devices' => '0'], 'max_devices'],
            'too many devices' => [['max_devices' => '101'], 'max_devices'],
            'unknown plan' => [['plan' => 'gold'], 'plan'],
            'plus without a date' => [['plan' => 'plus'], 'plan_until'],
            'plus with an impossible date' => [['plan' => 'plus', 'plan_until' => '2031-02-31'], 'plan_until'],
            'plus with a past date' => [['plan' => 'plus', 'plan_until' => '2020-01-01'], 'plan_until'],
            'long note' => [['limits_note' => str_repeat('a', 201)], 'limits_note'],
        ];
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[DataProvider('badInputs')]
    public function test_a_bad_value_changes_nothing(array $fields, string $field): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $alerts = count($this->channel->messages);

        $this->submit($account, $fields)->assertSessionHasErrors($field);

        // Klaida – savo tekstu, ne validacijos raktu (projekte nėra lang/lt/validation.php).
        $message = session('errors')->first($field);
        $this->assertStringNotContainsString('validation.', $message);
        $this->assertNotSame('', $message);

        $fresh = Account::query()->findOrFail($account->id);
        $this->assertSame(Plan::Free, $fresh->plan);
        $this->assertNull($fresh->plan_until);
        $this->assertNull($fresh->quota_bytes);
        $this->assertNull($fresh->max_file_bytes);
        $this->assertNull($fresh->max_devices);
        $this->assertNull($fresh->limits_note);
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->count());
        $this->assertSame($alerts, count($this->channel->messages));
    }

    public function test_the_largest_file_that_fits_a_zip_part_is_accepted(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['max_file_mb' => '3583'])->assertSessionHasNoErrors();

        $this->assertSame(3583 * 1024 ** 2, $account->refresh()->max_file_bytes);
    }

    public function test_a_decimal_comma_is_accepted_for_the_quota_and_the_file_limit(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['quota_gb' => '20,5', 'max_file_mb' => '1,5'])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame((int) (20.5 * 1024 ** 3), $account->quota_bytes);
        $this->assertSame((int) (1.5 * 1024 ** 2), $account->max_file_bytes);
    }

    public function test_an_unchanged_form_is_refused_without_a_log_row_or_an_alert(): void
    {
        $account = $this->account('jonas');
        $this->signInAs(AdminRole::Owner);
        $alerts = count($this->channel->messages);

        $this->submit($account, [])->assertSessionHasErrors(['terms' => __('admin.terms.unchanged')]);

        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->count());
        $this->assertSame($alerts, count($this->channel->messages));
    }

    public function test_an_empty_field_returns_the_limit_to_the_tariff_and_the_log_says_null(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['quota_bytes' => 40 * 1024 ** 3, 'max_devices' => 7])->save();
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['quota_gb' => '', 'max_devices' => ''])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertNull($account->quota_bytes);
        $this->assertNull($account->max_devices);
        $this->assertSame(['quota_bytes' => null, 'max_devices' => null], ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole()->meta);
        $this->assertSame((int) config('ftdsk.quota.free_bytes'), Limits::for($account)->quotaShownBytes());
    }

    public function test_an_untouched_field_keeps_a_value_that_is_not_a_round_number_of_units(): void
    {
        $account = $this->account('jonas');
        $odd = (int) (1.5 * 1024 ** 3) + 7;
        $account->forceFill(['quota_bytes' => $odd])->save();
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['limits_note' => 'tik pastaba'])->assertSessionHasNoErrors();

        $this->assertSame($odd, $account->refresh()->quota_bytes);
        $this->assertSame(['note_changed' => true], ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole()->meta);
    }

    public function test_a_file_limit_that_is_not_a_round_number_of_megabytes_survives_a_save_of_another_field(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['max_file_bytes' => 1500000])->save();
        $this->signInAs(AdminRole::Owner);

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee('value="1.43"', false);
        $this->submit($account, ['max_devices' => '4'])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame(1500000, $account->max_file_bytes);
        $this->assertSame(4, $account->max_devices);
    }

    public function test_ftdsk_plus_is_refused_to_an_account_without_an_email(): void
    {
        $this->signInAs(AdminRole::Owner);
        $account = $this->account('be-pasto');
        $account->forceFill(['email' => null])->save();

        $this->submit($account, ['plan' => 'plus', 'plan_until' => now()->addYear()->format('Y-m-d')])
            ->assertSessionHasErrors(['plan' => __('admin.terms.email_required')]);

        $this->assertSame(Plan::Free, $account->refresh()->plan);
    }

    public function test_plus_without_an_end_date_and_plus_with_a_lapsed_date_can_be_saved_for_another_field(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['plan' => Plan::Plus])->save();
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['max_devices' => '3'])->assertSessionHasNoErrors();
        $this->assertNull($account->refresh()->plan_until);
        $this->assertSame(3, $account->max_devices);

        // Plus, kurio data jau praėjo, bet ftdsk:expire-plans dar nepaleista: kito lauko keitimas datos nelieskia.
        $lapsed = now()->subDay();
        $account->forceFill(['plan_until' => $lapsed])->save();
        $this->submit($account, ['max_devices' => '4'])->assertSessionHasNoErrors();
        $this->assertSame($lapsed->getTimestamp(), $account->refresh()->plan_until?->getTimestamp());
        $this->assertSame(4, $account->max_devices);
    }

    public function test_an_expired_account_keeps_its_old_end_date_and_cannot_return_to_plus_with_it(): void
    {
        $account = $this->account('jonas');
        $expired = now()->subDays(10);
        $account->forceFill(['plan' => Plan::Free, 'plan_until' => $expired])->save();
        $this->signInAs(AdminRole::Owner);

        // Free: forma plan_until rodo tuščią, jos nepaliesta data nekeičiama.
        $this->submit($account, ['max_devices' => '4'])->assertSessionHasNoErrors();
        $this->assertSame($expired->getTimestamp(), $account->refresh()->plan_until?->getTimestamp());

        // Atgal į Plus su ta pačia senąja data – ne; su nauja – taip.
        $this->submit($account, ['plan' => 'plus', 'plan_until' => $expired->format('Y-m-d')])->assertSessionHasErrors('plan_until');
        $this->assertSame(Plan::Free, $account->refresh()->plan);

        $new = now()->addMonths(6)->format('Y-m-d');
        $this->submit($account, ['plan' => 'plus', 'plan_until' => $new])->assertSessionHasNoErrors();
        $account->refresh();
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertSame($new, AccountTerms::date($account));
        $this->assertSame(Plan::Plus, $account->effectivePlan());
    }

    public function test_moving_plus_to_free_by_hand_changes_only_the_plan(): void
    {
        $account = $this->account('jonas');
        $until = now()->addMonths(3);
        $account->forceFill(['plan' => Plan::Plus, 'plan_until' => $until])->save();
        $this->signInAs(AdminRole::Owner);

        $this->submit($account, ['plan' => 'free', 'plan_until' => ''])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame(Plan::Free, $account->plan);
        $this->assertSame($until->getTimestamp(), $account->plan_until?->getTimestamp());
        $this->assertSame(['plan' => 'free'], ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole()->meta);
    }

    public function test_the_end_date_left_in_the_field_is_ignored_when_the_plan_becomes_free(): void
    {
        $account = $this->account('jonas');
        $until = now()->addMonths(3);
        $account->forceFill(['plan' => Plan::Plus, 'plan_until' => $until])->save();
        $this->signInAs(AdminRole::Owner);

        // Forma Plus paskyrai rodo datą; operatorius pakeičia tik tarifą ir datos nenuvalo.
        $this->submit($account, ['plan' => 'free'])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame(Plan::Free, $account->plan);
        $this->assertSame($until->getTimestamp(), $account->plan_until?->getTimestamp());
    }

    public function test_extending_plus_changes_only_the_end_date(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['plan' => Plan::Plus, 'plan_until' => now()->addMonth()->endOfDay()])->save();
        $this->signInAs(AdminRole::Owner);
        $new = now()->addYears(2)->format('Y-m-d');

        $this->submit($account, ['plan_until' => $new])->assertSessionHasNoErrors();

        $this->assertSame($new, AccountTerms::date($account->refresh()));
        $this->assertSame(['plan_until' => $new], ActionLogEntry::query()->where('action', LoggedAction::AccountTermsChanged->value)->sole()->meta);
    }

    /**
     * Forma siunčiama su dabartinėmis paskyros reikšmėmis (kaip ją užpildo ekranas), perrašytomis $fields.
     *
     * @param  array<string, string>  $fields
     */
    private function submit(Account $account, array $fields): TestResponse
    {
        $fresh = Account::query()->findOrFail($account->id);
        $current = [
            'plan' => $fresh->plan->value,
            'plan_until' => $fresh->plan === Plan::Plus ? AccountTerms::date($fresh) : '',
            'quota_gb' => AccountTerms::units($fresh->quota_bytes, AccountTerms::BYTES_PER_GB),
            'max_file_mb' => AccountTerms::units($fresh->max_file_bytes, AccountTerms::BYTES_PER_MB),
            'max_devices' => (string) $fresh->max_devices,
            'limits_note' => (string) $fresh->limits_note,
        ];

        $response = $this->from('/admin/accounts/'.$account->id)->post('/admin/accounts/'.$account->id.'/terms', [
            ...$current,
            ...$fields,
            'code' => TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp()),
        ]);

        // Kitas veiksmas – kitas 30 s žingsnis: kodas priimamas vieną kartą (D-203).
        $this->travel(30)->seconds();

        return $response;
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
}
