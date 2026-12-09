<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\AdminRole;
use App\Enums\Plan;
use App\Jobs\SendLoginLink;
use App\Mail\LoginLink;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Models\LoginToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use RuntimeException;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * W4: prisijungimo nuoroda iš administravimo (D-204): owner ir support, su šviežiu kodu, tik į išsaugotą paskyros
 * el. paštą ir tuo pačiu keliu kaip vieša forma (SendLoginLink → LoginLinkIssuer); savo riba vienai paskyrai;
 * žurnalo eilutė ir užduotis eilėje – kartu arba nieko; perspėjime be el. pašto.
 */
class AdminSendLoginLinkTest extends TestCase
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
        // Žingsnio vidurys; po prisijungimo laikas pastumiamas 30 s, kad veiksmui būtų naujas kodas.
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
    }

    public function test_the_form_is_shown_to_both_roles_only_when_the_account_has_an_email(): void
    {
        $withEmail = $this->account('jonas');
        $withoutEmail = $this->accountWithoutEmail('petras');

        foreach ([AdminRole::Owner, AdminRole::Support] as $role) {
            $this->signInAs($role, $role->value.'@example.lt');

            $this->get('/admin/accounts/'.$withEmail->id)
                ->assertOk()
                ->assertSee(route('admin.accounts.login-link', ['id' => $withEmail->id]))
                ->assertSee('autocomplete="one-time-code"', false);
            $this->get('/admin/accounts/'.$withoutEmail->id)
                ->assertOk()
                ->assertDontSee(route('admin.accounts.login-link', ['id' => $withoutEmail->id]));

            $this->post('/admin/logout');
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_support_sends_the_link_to_the_saved_email_through_the_same_path_as_the_public_form(): void
    {
        Queue::fake();
        Mail::fake();
        $account = $this->account('jonas');
        // Patvirtinta paskyra (G2): be įrenginio, kvietimo ir patvirtinimo žymos ji laikoma nauja registracija, o jai laiškas kitoks.
        $account->forceFill(['email_verified_at' => now()])->save();
        $support = $this->signInAs(AdminRole::Support);

        $this->send($account)
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHas('admin_login_link_sent', true);

        // Ta pati užduotis kaip viešos formos: eilėje – tik adresas; ją įvykdžius žetonas sukuriamas ir laiškas
        // išeina į paskyros adresą. Užduotis paimama iš netikros eilės ir įvykdoma čia, aiškiai.
        $job = Queue::pushed(SendLoginLink::class)->sole();
        $this->assertSame('jonas@example.lt', $job->email);
        $this->assertSame((string) config('ftdsk.login.mail_queue'), $job->queue);
        $this->app->call([$job, 'handle']);
        Mail::assertSent(LoginLink::class, fn (LoginLink $mail): bool => $mail->hasTo('jonas@example.lt'));
        Mail::assertSentCount(1);
        $this->assertSame(1, LoginToken::query()->where('account_id', $account->id)->count());

        $entry = ActionLogEntry::query()->where('action', 'login_link_sent')->sole();
        $this->assertSame(ActorType::Admin, $entry->actor_type);
        $this->assertSame($support->id, $entry->actor_id);
        $this->assertSame('account', $entry->target_type);
        $this->assertSame($account->id, $entry->target_id);
        $this->assertNull($entry->meta);

        $alert = (string) end($this->channel->messages);
        $this->assertSame('ftdsk admin: send_login_link by admin '.$support->id.', account '.$account->id.'.', $alert);
        $this->assertStringNotContainsString('jonas', $alert);

        $this->get('/admin/accounts/'.$account->id)->assertSee(__('admin.login_link.sent'));
    }

    public function test_only_the_address_goes_to_the_queue(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $this->signInAs();

        $this->send($account)->assertRedirect('/admin/accounts/'.$account->id);

        Queue::assertPushed(SendLoginLink::class, fn (SendLoginLink $job): bool => $job->email === 'jonas@example.lt');
        Queue::assertPushed(SendLoginLink::class, 1);
    }

    public function test_an_account_without_an_email_gets_nothing(): void
    {
        Queue::fake();
        $account = $this->accountWithoutEmail('petras');
        $this->signInAs();

        $this->from('/admin/accounts/'.$account->id)->send($account)
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHasErrors(['login_link' => __('admin.login_link.no_email')]);

        Queue::assertNothingPushed();
        $this->assertFalse(ActionLogEntry::query()->where('action', 'login_link_sent')->exists());
    }

    public function test_an_unknown_account_is_404_and_sends_nothing(): void
    {
        Queue::fake();
        $this->signInAs();

        $this->post('/admin/accounts/'.Str::ulid().'/login-link', ['code' => $this->code()])->assertNotFound();

        Queue::assertNothingPushed();
        $this->assertFalse(ActionLogEntry::query()->where('action', 'login_link_sent')->exists());
    }

    public function test_the_admin_limit_is_per_account(): void
    {
        Queue::fake();
        $jonas = $this->account('jonas');
        $petras = $this->account('petras');
        $this->signInAs();
        $limit = (int) config('ftdsk.admin.login_links_per_account');

        for ($i = 0; $i < $limit; $i++) {
            $this->travel(30)->seconds();
            $this->send($jonas)->assertSessionHasNoErrors();
        }

        $this->travel(30)->seconds();
        // Riba skaičiuojama nuo pirmo laiško: iki jos pabaigos liko decay − (limit × 30 s), suapvalinta aukštyn iki minučių.
        $minutes = (int) ceil((60 * (int) config('ftdsk.admin.login_links_decay_minutes') - 30 * $limit) / 60);
        $this->from('/admin/accounts/'.$jonas->id)->send($jonas)
            ->assertSessionHasErrors(['login_link' => __('admin.login_link.too_many', ['minutes' => $minutes])]);

        // Kita paskyra – savo riba.
        $this->travel(30)->seconds();
        $this->send($petras)->assertSessionHasNoErrors();

        Queue::assertPushed(SendLoginLink::class, $limit + 1);
        $this->assertSame($limit, ActionLogEntry::query()->where('action', 'login_link_sent')->where('target_id', $jonas->id)->count());
    }

    public function test_a_wrong_code_sends_nothing(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $this->signInAs();

        $this->from('/admin/accounts/'.$account->id)->send($account, '000000')
            ->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);

        Queue::assertNothingPushed();
        $this->assertFalse(ActionLogEntry::query()->where('action', 'login_link_sent')->exists());
    }

    public function test_when_the_log_row_cannot_be_written_nothing_is_queued(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $this->signInAs();
        $alerts = count($this->channel->messages);
        ActionLogEntry::creating(fn (ActionLogEntry $entry) => $entry->action === 'login_link_sent'
            ? throw new RuntimeException('action_log is down')
            : null);

        $this->send($account)->assertServerError();

        Queue::assertNothingPushed();
        $this->assertCount($alerts, $this->channel->messages);
    }

    public function test_when_the_job_cannot_be_queued_the_log_row_is_rolled_back(): void
    {
        $account = $this->account('jonas');
        $this->signInAs();
        // Eilė neprieinama jau po to, kai žurnalo eilutė įrašyta: transakcija turi ją atšaukti.
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue is down'));

        $this->send($account)->assertServerError();

        $this->assertFalse(ActionLogEntry::query()->where('action', 'login_link_sent')->exists());
    }

    public function test_admin_letters_do_not_use_up_the_public_form_limits(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $this->signInAs();

        $this->send($account)->assertSessionHasNoErrors();

        // Viešos formos ribos (LoginController::send) skaičiuoja tinklą ir adresą; administravimo laiškas jų nekeičia.
        $this->assertSame(0, RateLimiter::attempts('login-email-day:'.hash('sha256', 'jonas@example.lt')));
        $this->assertSame(1, RateLimiter::attempts('admin-login-link:'.$account->id));
    }

    private function accountWithoutEmail(string $slug): Account
    {
        $account = new Account;
        $account->slug = $slug;
        $account->plan = Plan::Free;
        $account->save();

        return $account;
    }

    /**
     * Prisijungia ir pastumia laiką vienu žingsniu: prisijungimo kodas sunaudotas, veiksmui reikia naujo.
     */
    private function signInAs(AdminRole $role = AdminRole::Owner, string $email = self::ADMIN_EMAIL): Admin
    {
        $admin = Admin::findByEmail($email) ?? $this->createAdmin($email);
        $admin->role = $role;
        $admin->save();
        $this->loginAsAdmin($email)->assertRedirect('/admin');
        $this->travel(30)->seconds();

        return $admin;
    }

    private function send(Account $account, ?string $code = null): TestResponse
    {
        return $this->post('/admin/accounts/'.$account->id.'/login-link', ['code' => $code ?? $this->code()]);
    }

    private function code(): string
    {
        return TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp());
    }
}
