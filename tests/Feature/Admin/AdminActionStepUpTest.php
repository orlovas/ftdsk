<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\AdminAction;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use App\Models\ActionLogEntry;
use App\Services\ActionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;
use ValueError;

/**
 * W2: rašymo veiksmo vartai AuthorizeAdminAction – vaidmuo ir šviežias TOTP kodas (D-203, D-204).
 * Tikrų veiksmų maršrutų dar nėra (W3–W5), todėl maršrutai registruojami tik šiame teste, ta pačia middleware tvarka kaip
 * /admin grupė routes/web.php: web → AuthenticateAdmin → AuthorizeAdminAction.
 */
class AdminActionStepUpTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    /** @var list<string> veiksmai, kurių valdiklis iš tikrųjų buvo paleistas */
    private array $performed = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
        // Žingsnio vidurys: prisijungimas ir kodai teste tame pačiame 30 s žingsnyje, kol laikas nepastumtas.
        $this->travelTo(now()->startOfMinute()->addSeconds(15));

        Route::middleware('web')->prefix('admin')->name('admin.')->group(function () {
            Route::middleware(AuthenticateAdmin::class)->group(function () {
                foreach (AdminAction::cases() as $action) {
                    Route::post('/w2-test/'.$action->value, function () use ($action) {
                        $this->performed[] = $action->value;

                        return response('done');
                    })->middleware(AuthorizeAdminAction::for($action))->name('w2-test.'.$action->value);
                }
                // Trys dalys ir „_“: galerijos POST /{photographer}/{gallery} šito kelio nepagauna.
                Route::post('/w2-test/no_such_action', fn () => response('done'))
                    ->middleware(AuthorizeAdminAction::class.':no_such_action')->name('w2-test.unknown');
            });
        });
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_the_role_matrix(): void
    {
        foreach (AdminAction::cases() as $action) {
            $this->assertTrue($action->allows(AdminRole::Owner), $action->value);
            $this->assertSame($action === AdminAction::SendLoginLink, $action->allows(AdminRole::Support), $action->value);
            $this->assertTrue($action->needsStepUp(), $action->value);
        }
    }

    public function test_an_owner_with_a_fresh_code_passes_once_and_the_same_code_is_refused(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin()->assertRedirect('/admin');
        $this->travel(30)->seconds();

        $this->act(AdminAction::IssueInvite, $this->code())->assertOk()->assertSee('done');
        $this->assertSame(intdiv(now()->getTimestamp(), 30), $admin->refresh()->totp_last_step);

        $this->act(AdminAction::IssueInvite, $this->code())->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
        $this->act(AdminAction::ChangeEmail, $this->code())->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);

        $this->assertSame(['issue_invite'], $this->performed);
    }

    public function test_the_code_used_to_log_in_is_not_accepted_for_an_action(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin()->assertRedirect('/admin');

        $this->act(AdminAction::IssueInvite, $this->code())->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);

        $this->assertSame([], $this->performed);
        $entry = ActionLogEntry::query()->where('action', 'step_up_failed')->sole();
        $this->assertSame(ActorType::Admin, $entry->actor_type);
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertNull($entry->target_type);
        $this->assertSame(['action' => 'issue_invite'], $entry->meta);
        $this->assertSame('10.9.9.9', $entry->ip);
        // Pirmoji žinutė – apie prisijungimą, antroji – serijos pradžia, be el. pašto.
        $this->assertCount(2, $this->channel->messages);
        $this->assertStringStartsWith('ftdsk admin ALERT: 1 failed admin action code(s) since', $this->channel->messages[1]);
        $this->assertStringContainsString('(step_up_failed)', $this->channel->messages[1]);
        $this->assertStringNotContainsString(self::ADMIN_EMAIL, implode("\n", $this->channel->messages));
    }

    public function test_a_missing_or_wrong_code_gives_the_same_error_and_does_nothing(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin();
        $step = $admin->refresh()->totp_last_step;
        $this->travel(30)->seconds();

        // Ankstesnis už prisijungimo žingsnis, ne skaičiai, tuščia, ne eilutė – visi ta pačia klaida.
        foreach ([null, '', '000000', 'abcdef', $this->code(-2), ['x']] as $code) {
            $this->act(AdminAction::IssueInvite, $code)
                ->assertRedirect('/admin')
                ->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
            // Atmestas kodas negrįžta į formą (dontFlash).
            $this->assertNull(session()->getOldInput('code'));
            // Kiekvienas atvejis turi pasiekti consume(), ne ribą: atvejų daugiau nei step_up_failures.
            RateLimiter::clear('admin-step-up:'.$admin->id);
        }

        $this->assertSame([], $this->performed);
        $this->assertSame($step, $admin->refresh()->totp_last_step);
    }

    public function test_support_gets_403_on_an_owner_action_without_spending_the_code_and_may_send_a_login_link(): void
    {
        $support = $this->createAdmin('help@example.lt');
        $support->role = AdminRole::Support;
        $support->save();
        $this->loginAsAdmin('help@example.lt')->assertRedirect('/admin');
        $step = $support->refresh()->totp_last_step;
        $this->travel(30)->seconds();

        $this->act(AdminAction::IssueInvite, $this->code())->assertForbidden();
        $this->act(AdminAction::ChangeEmail, $this->code())->assertForbidden();
        $this->assertSame($step, $support->refresh()->totp_last_step);
        $this->assertSame(0, ActionLogEntry::query()->where('action', 'step_up_failed')->count());

        // Tas pats kodas dar nesunaudotas: tinka leidžiamam veiksmui.
        $this->act(AdminAction::SendLoginLink, $this->code())->assertOk();
        $this->assertSame(['send_login_link'], $this->performed);
    }

    public function test_without_login_an_action_sends_to_the_login_page(): void
    {
        $this->createAdmin();

        $this->act(AdminAction::SendLoginLink, $this->code())->assertRedirect('/admin/login');
        $this->assertSame([], $this->performed);
    }

    public function test_after_the_failure_limit_even_a_right_code_is_refused_until_the_lockout_ends(): void
    {
        $admin = $this->createAdmin();
        $this->loginAsAdmin();
        $limit = (int) config('ftdsk.admin.step_up_failures');

        for ($i = 0; $i < $limit; $i++) {
            $this->act(AdminAction::IssueInvite, '000000')->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
        }

        $entries = ActionLogEntry::query()->where('action', 'step_up_failed')->orderBy('id')->pluck('meta')->all();
        $this->assertCount($limit, $entries);
        $this->assertSame(['action' => 'issue_invite'], $entries[0]);
        $this->assertSame(['action' => 'issue_invite', 'locked' => true], $entries[$limit - 1]);

        $this->travel(30)->seconds();
        $step = $admin->refresh()->totp_last_step;
        $this->act(AdminAction::IssueInvite, $this->code())->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
        // Ribos atmestas bandymas: kodas netikrintas (nesunaudotas), eilutės ir naujos žinutės nėra.
        $this->assertSame($step, $admin->refresh()->totp_last_step);
        $this->assertSame($limit, ActionLogEntry::query()->where('action', 'step_up_failed')->count());
        $this->assertCount(2, $this->channel->messages);
        $this->assertSame([], $this->performed);

        // Užraktas laikosi visą step_up_lockout_minutes nuo pirmos nesėkmės: minute anksčiau šviežias kodas vis dar atmetamas.
        $this->travel((int) config('ftdsk.admin.step_up_lockout_minutes') - 1)->minutes();
        $this->act(AdminAction::IssueInvite, $this->code())->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
        $this->assertSame($step, $admin->refresh()->totp_last_step);

        // Pasibaigus užraktui šviežias kodas vėl tinka.
        $this->travel(90)->seconds();
        $this->act(AdminAction::IssueInvite, $this->code())->assertOk();
        $this->assertSame(['issue_invite'], $this->performed);
    }

    public function test_a_success_clears_the_failure_count(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();
        $limit = (int) config('ftdsk.admin.step_up_failures');

        for ($i = 0; $i < $limit - 1; $i++) {
            $this->act(AdminAction::IssueInvite, '000000');
        }
        $this->travel(30)->seconds();
        $this->act(AdminAction::IssueInvite, $this->code())->assertOk();

        $this->act(AdminAction::IssueInvite, '000000');
        $this->travel(30)->seconds();
        $this->act(AdminAction::IssueInvite, $this->code())->assertOk();
        $this->assertSame(['issue_invite', 'issue_invite'], $this->performed);
    }

    public function test_an_unknown_action_parameter_fails_loudly(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();
        $this->withoutExceptionHandling();

        $this->expectException(ValueError::class);
        $this->post('/admin/w2-test/no_such_action', ['code' => $this->code(1)]);
    }

    public function test_the_log_meta_action_takes_only_admin_action_values(): void
    {
        $log = app(ActionLog::class);
        $log->cli(LoggedAction::StepUpFailed, null, ['action' => 'change_email', 'locked' => true]);

        foreach (['delete_account', 'owner@example.lt', 123456, true, ['issue_invite']] as $value) {
            try {
                $log->cli(LoggedAction::StepUpFailed, null, ['action' => $value]);
                $this->fail('meta action accepted: '.json_encode($value));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([['action' => 'change_email', 'locked' => true]], ActionLogEntry::query()->pluck('meta')->all());
    }

    private function act(AdminAction $action, mixed $code): TestResponse
    {
        $data = $code === null ? [] : ['code' => $code];

        return $this->from('/admin')->post('/admin/w2-test/'.$action->value, $data);
    }

    /**
     * Kodas, kurį programėlė rodytų po $stepsAhead žingsnių (neigiamas – praeityje).
     */
    private function code(int $stepsAhead = 0): string
    {
        return TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp() + 30 * $stepsAhead);
    }
}
