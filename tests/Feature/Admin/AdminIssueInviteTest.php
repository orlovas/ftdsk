<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\ActorType;
use App\Enums\AdminRole;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Models\Invite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use RuntimeException;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * W3: kvietimo išdavimas iš administravimo (D-209): tik owner su šviežiu kodu, per InviteIssuer kaip ftdsk:invite,
 * nuoroda rodoma vieną kartą ir nepatenka nei į sesiją, nei į žurnalą, nei į perspėjimą; kvietimas ir žurnalo eilutė –
 * kartu arba nieko.
 */
class AdminIssueInviteTest extends TestCase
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

    public function test_an_owner_sees_the_form_and_a_link_to_it(): void
    {
        $this->signInAs();

        $this->get('/admin/invites')->assertOk()->assertSee(route('admin.invites.create'));
        $this->get('/admin/invites/new')
            ->assertOk()
            ->assertSee(__('admin.invites.new'))
            ->assertSee('name="plan"', false)
            ->assertSee('name="days"', false)
            ->assertSee('name="slug"', false)
            ->assertSee('autocomplete="one-time-code"', false);
    }

    public function test_the_address_hint_of_the_form_follows_the_way_addresses_are_shared(): void
    {
        $this->signInAs();

        $this->get('/admin/invites/new')->assertSee('localhost/{adreso dalis}/…');

        config(['ftdsk.subdomains.links' => true]);

        $this->get('/admin/invites/new')->assertSee('{adreso dalis}.localhost/…');
    }

    public function test_support_gets_neither_the_form_nor_the_action_and_keeps_the_code(): void
    {
        $support = $this->signInAs(AdminRole::Support);
        $step = $support->refresh()->totp_last_step;

        $this->get('/admin/invites')->assertOk()->assertDontSee(route('admin.invites.create'));
        $this->get('/admin/invites/new')->assertForbidden();
        $this->issue(['plan' => 'free', 'slug' => 'jonas'])->assertForbidden();

        $this->assertSame(0, Invite::query()->count());
        $this->assertSame(0, Account::query()->count());
        $this->assertSame($step, $support->refresh()->totp_last_step);
        $this->assertFalse(ActionLogEntry::query()->where('action', 'invite_issued')->exists());
    }

    public function test_an_owner_issues_an_invite_and_sees_the_link_once(): void
    {
        $admin = $this->signInAs();

        $response = $this->issue(['plan' => 'plus', 'days' => '14', 'slug' => 'jonas'])
            ->assertOk()
            ->assertSee(__('admin.issue.done'))
            ->assertSee(__('admin.issue.link_once'));
        $token = $this->tokenFrom($response);

        $invite = Invite::findByToken($token);
        $this->assertNotNull($invite);
        $this->assertSame(Plan::Plus, $invite->plan);
        $this->assertSame((int) config('ftdsk.invite.max_devices'), $invite->max_devices);
        $this->assertTrue($invite->expires_at->equalTo(now()->addDays(14)));
        $account = $invite->account;
        $this->assertNotNull($account);
        $this->assertSame('jonas', $account->slug);
        $this->assertSame(Plan::Plus, $account->plan);

        // Žurnalas: kas, kam ir su kokiais parametrais; be nuorodos ir adreso dalies.
        $entry = ActionLogEntry::query()->where('action', 'invite_issued')->sole();
        $this->assertSame(ActorType::Admin, $entry->actor_type);
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame('invite', $entry->target_type);
        $this->assertSame($invite->id, $entry->target_id);
        $this->assertSame(['plan' => 'plus', 'valid_days' => 14], $entry->meta);

        // Perspėjimas: veiksmas, administratoriaus ir kvietimo id; be nuorodos, adreso dalies ir el. pašto.
        $alert = (string) end($this->channel->messages);
        $this->assertSame('ftdsk admin: issue_invite by admin '.$admin->id.', invite '.$invite->id.'.', $alert);

        // Žetonas niekur nelieka: nei sesijoje (nukreipimo su flash nėra), nei žurnale, nei perspėjimuose.
        $this->assertStringNotContainsString($token, (string) json_encode(session()->all()));
        $this->assertStringNotContainsString($token, (string) json_encode(ActionLogEntry::query()->get()->toArray()));
        $this->assertStringNotContainsString($token, implode("\n", $this->channel->messages));
        $this->assertStringNotContainsString('jonas', $alert);
        $this->assertStringNotContainsString(self::ADMIN_EMAIL, $alert);
    }

    public function test_empty_days_and_slug_mean_the_defaults_like_the_command(): void
    {
        $this->signInAs();

        $token = $this->tokenFrom($this->issue(['plan' => 'free', 'days' => '', 'slug' => ''])->assertOk());

        $invite = Invite::findByToken($token);
        $this->assertNotNull($invite);
        $this->assertSame(Plan::Free, $invite->plan);
        $this->assertNull($invite->account_id);
        $days = (int) config('ftdsk.invite.valid_days');
        $this->assertTrue($invite->expires_at->equalTo(now()->addDays($days)));
        $this->assertSame(['plan' => 'free', 'valid_days' => $days], ActionLogEntry::query()->where('action', 'invite_issued')->sole()->meta);
        $this->assertSame(0, Account::query()->count());
    }

    public function test_a_taken_or_bad_slug_issues_nothing_and_logs_nothing(): void
    {
        $this->account('jonas');
        $this->signInAs();

        // Kodas sunaudojamas prieš formos patikrą (vartai – middleware): kiekvienam bandymui – naujas žingsnis.
        foreach (['jonas' => __('ftdsk.slug.taken'), 'Jonas!' => __('ftdsk.slug.format'), 'admin' => __('ftdsk.slug.reserved')] as $slug => $error) {
            $this->travel(30)->seconds();
            $this->from('/admin/invites/new')->post('/admin/invites', ['plan' => 'free', 'slug' => $slug, 'code' => $this->code()])
                ->assertRedirect('/admin/invites/new')
                ->assertSessionHasErrors(['slug' => $error]);
        }

        $this->assertSame(0, Invite::query()->count());
        $this->assertSame(1, Account::query()->count());
        $this->assertFalse(ActionLogEntry::query()->where('action', 'invite_issued')->exists());
    }

    public function test_bad_plan_or_days_issue_nothing(): void
    {
        $this->signInAs();
        $max = (int) config('ftdsk.admin.invite_max_days');

        foreach ([['plan' => 'gold'], ['plan' => 'free', 'days' => '0'], ['plan' => 'free', 'days' => (string) ($max + 1)], ['plan' => 'free', 'days' => 'x']] as $input) {
            $this->travel(30)->seconds();
            $this->from('/admin/invites/new')->post('/admin/invites', [...$input, 'code' => $this->code()])
                ->assertRedirect('/admin/invites/new')
                ->assertSessionHasErrors([array_key_last($input)]);
        }

        $this->assertSame(0, Invite::query()->count());
        $this->assertFalse(ActionLogEntry::query()->where('action', 'invite_issued')->exists());
    }

    public function test_a_wrong_or_reused_code_issues_nothing(): void
    {
        $this->signInAs();

        // Kodas, kuriuo ką tik prisijungta (tas pats žingsnis), ir neteisingas – ta pati klaida.
        $this->travel(-30)->seconds();
        $this->issue(['plan' => 'free'])->assertRedirect('/admin/invites/new')->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);
        $this->travel(30)->seconds();
        $this->issue(['plan' => 'free'], '000000')->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);

        $this->assertSame(0, Invite::query()->count());
        $this->assertFalse(ActionLogEntry::query()->where('action', 'invite_issued')->exists());
        $this->assertSame(2, ActionLogEntry::query()->where('action', 'step_up_failed')->count());
    }

    public function test_sending_the_form_again_with_the_same_code_issues_nothing_more_and_the_page_is_not_stored(): void
    {
        $this->signInAs();
        $code = $this->code();

        $response = $this->issue(['plan' => 'free'], $code)->assertOk();
        // Nuoroda rodoma vieną kartą: puslapio naršyklė nesaugo (AuthenticateAdmin).
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Atnaujintas puslapis = ta pati forma su tuo pačiu kodu tame pačiame žingsnyje.
        $this->issue(['plan' => 'free'], $code)->assertSessionHasErrors(['code' => __('admin.step_up.failed')]);

        $this->assertSame(1, Invite::query()->count());
        $this->assertSame(1, ActionLogEntry::query()->where('action', 'invite_issued')->count());
    }

    public function test_when_the_log_row_cannot_be_written_no_invite_and_no_account_remain(): void
    {
        $this->signInAs();
        $alerts = count($this->channel->messages);
        // Žurnalo eilutė krenta jau po to, kai InviteIssuer įrašė kvietimą ir paskyrą: transakcija turi atšaukti abu.
        ActionLogEntry::creating(fn (ActionLogEntry $entry) => $entry->action === 'invite_issued'
            ? throw new RuntimeException('action_log is down')
            : null);

        $this->issue(['plan' => 'plus', 'slug' => 'jonas'])->assertServerError();

        $this->assertSame(0, Invite::query()->count());
        $this->assertSame(0, Account::query()->count());
        $this->assertCount($alerts, $this->channel->messages);
    }

    /**
     * Prisijungia ir pastumia laiką vienu žingsniu: prisijungimo kodas sunaudotas, veiksmui reikia naujo.
     */
    private function signInAs(AdminRole $role = AdminRole::Owner): Admin
    {
        $admin = $this->createAdmin();
        $admin->role = $role;
        $admin->save();
        $this->loginAsAdmin()->assertRedirect('/admin');
        $this->travel(30)->seconds();

        return $admin;
    }

    /**
     * @param  array<string, string>  $input
     */
    private function issue(array $input, ?string $code = null): TestResponse
    {
        return $this->from('/admin/invites/new')->post('/admin/invites', [...$input, 'code' => $code ?? $this->code()]);
    }

    private function code(): string
    {
        return TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp());
    }

    private function tokenFrom(TestResponse $response): string
    {
        $prefix = preg_quote(rtrim(route('invite.show', ['token' => 'X']), 'X'), '/');
        $this->assertMatchesRegularExpression('/value="'.$prefix.'([^"]+)"/', (string) $response->getContent());
        preg_match('/value="'.$prefix.'([^"]+)"/', (string) $response->getContent(), $found);

        return $found[1];
    }
}
