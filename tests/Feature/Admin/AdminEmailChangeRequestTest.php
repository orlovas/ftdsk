<?php

namespace Tests\Feature\Admin;

use App\Alerts\AlertChannel;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Jobs\SendEmailChangeLink;
use App\Mail\EmailChangeLink;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Models\EmailChangeRequest;
use App\Services\EmailChangeIssuer;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * W5a (D-208, D-306): administratorius (owner, šviežias kodas) prašo pakeisti paskyros el. paštą. Adresas tikrinamas kaip
 * fotografo pirmas adresas; užimtas – atsisakymas be „kieno“. Laiškas tik naujam adresui, žetonas – tik užduotyje,
 * naujas prašymas užgesina ankstesnį; žurnale ir perspėjime – be adreso.
 */
class AdminEmailChangeRequestTest extends TestCase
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

    public function test_the_owner_requests_a_change_and_only_ids_reach_the_log_and_the_alert(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $admin = $this->signInAs(AdminRole::Owner);

        $this->get('/admin/accounts/'.$account->id)->assertOk()->assertSee(route('admin.accounts.email-change', ['id' => $account->id]), false);

        $this->request($account, ' Naujas@Example.LT ')
            ->assertRedirect('/admin/accounts/'.$account->id)
            ->assertSessionHas('admin_email_change_sent');

        Queue::assertPushed(SendEmailChangeLink::class, fn (SendEmailChangeLink $job): bool => $job->accountId === $account->id
            && $job->newEmail === 'naujas@example.lt');

        $entry = ActionLogEntry::query()->where('action', LoggedAction::EmailChangeRequested->value)->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame($account->id, $entry->target_id);
        $this->assertNull($entry->meta);

        $alert = $this->channel->messages[count($this->channel->messages) - 1];
        $this->assertSame('ftdsk admin: change_email by admin '.$admin->id.', account '.$account->id.'.', $alert);
        $this->assertSame('jonas@example.lt', $account->refresh()->email);
    }

    public function test_support_a_taken_address_and_a_bad_address_are_refused_without_saying_whose(): void
    {
        Queue::fake();
        $account = $this->account('jonas');
        $this->account('petras');

        $this->signInAs(AdminRole::Support, 'help@example.lt');
        $this->request($account, 'naujas@example.lt')->assertSessionHasErrors('code');
        $this->post('/admin/logout');
        $this->app['auth']->forgetGuards();

        $this->signInAs(AdminRole::Owner);
        $this->request($account, 'PETRAS@example.lt')->assertSessionHasErrors(['new_email' => __('ftdsk.email.taken')]);
        $this->travel(30)->seconds();
        $this->request($account, 'ne-adresas')->assertSessionHasErrors(['new_email' => __('ftdsk.email.invalid')]);

        Queue::assertNothingPushed();
        $this->assertSame(0, ActionLogEntry::query()->where('action', LoggedAction::EmailChangeRequested->value)->count());
    }

    public function test_the_link_goes_only_to_the_new_address_and_a_new_request_puts_out_the_old_one(): void
    {
        Mail::fake();
        $account = $this->account('jonas');

        (new SendEmailChangeLink($account->id, 'naujas@example.lt'))->handle(app(EmailChangeIssuer::class));
        $first = EmailChangeRequest::query()->sole();
        $this->assertTrue($first->usable());
        $this->assertEqualsWithDelta(now()->addHours(24)->getTimestamp(), $first->expires_at->getTimestamp(), 1);

        $url = null;
        Mail::assertSent(EmailChangeLink::class, function (EmailChangeLink $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('naujas@example.lt') && ! $mail->hasTo('jonas@example.lt') && str_contains($mail->render(), $mail->url);
        });
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/email/', (string) $url);
        $token = substr((string) $url, strrpos((string) $url, '/') + 1);
        $this->assertSame(SecretToken::hash($token), $first->token_hash);

        $this->travel(1)->minutes();
        (new SendEmailChangeLink($account->id, 'kitas@example.lt'))->handle(app(EmailChangeIssuer::class));

        $this->assertFalse($first->refresh()->usable());
        $this->assertSame(['kitas@example.lt'], EmailChangeRequest::query()->get()->filter->usable()->pluck('new_email')->values()->all());
    }

    public function test_requests_older_than_thirty_days_are_deleted(): void
    {
        Mail::fake();
        $account = $this->account('jonas');
        app(EmailChangeIssuer::class)->send($account->id, 'a@example.lt');
        $this->travel(31)->days();
        app(EmailChangeIssuer::class)->send($account->id, 'b@example.lt');

        $this->artisan('ftdsk:prune-email-changes')->expectsOutput('deleted 1 request(s)')->assertSuccessful();

        $this->assertSame(['b@example.lt'], EmailChangeRequest::query()->pluck('new_email')->all());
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

    private function request(Account $account, string $email): TestResponse
    {
        return $this->from('/admin/accounts/'.$account->id)->post('/admin/accounts/'.$account->id.'/email-change', [
            'new_email' => $email,
            'code' => TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp()),
        ]);
    }
}
