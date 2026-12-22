<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\ContentReport;
use App\Models\LoginToken;
use App\Reports\ReportTarget;
use App\Services\LoginMailLimiter;
use App\Support\HumanCheck;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\Feature\Admin\CreatesAdmins;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

class AccessHardeningTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_human_check_token_is_single_use_expires_and_is_not_burned_by_too_fast_submission(): void
    {
        Queue::fake();
        Mail::fake();
        $this->app->instance(AlertChannel::class, new FakeAlertChannel);

        $started = HumanCheck::fields()['started'];
        $reportStarted = HumanCheck::fields()['started'];
        $this->travel(10)->seconds();

        $this->asNewBrowser()
            ->post(route('register.store'), [
                'email' => 'first@example.com',
                'slug' => 'first-photo',
                'terms' => '1',
                'started' => $started,
            ])
            ->assertRedirect(route('register'));
        $this->assertDatabaseHas('accounts', ['email' => 'first@example.com']);

        $this->asNewBrowser()
            ->post(route('register.store'), [
                'email' => 'second@example.com',
                'slug' => 'second-photo',
                'terms' => '1',
                'started' => $started,
            ])
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('accounts', ['email' => 'second@example.com']);

        $reportPayload = [
            'url' => 'https://ftd.sk/first-photo/galerija',
            'category' => 'copyright',
            'explanation' => 'Kopija be leidimo.',
            'reporter_email' => 'reporter@example.com',
            'good_faith' => '1',
            'started' => $reportStarted,
        ];

        $this->asNewBrowser()->post(route('report.store'), $reportPayload)->assertRedirect(route('report'))->assertSessionDoesntHaveErrors();
        $this->assertSame(1, ContentReport::query()->count());

        // Pakartota ta pati forma: žmogus mato klaidą (pranešimas nesiunčiamas du kartus ir nenutylimas).
        $this->asNewBrowser()->from(route('report'))->post(route('report.store'), $reportPayload)
            ->assertRedirect(route('report'))
            ->assertSessionHasErrors('form');
        $this->assertSame(1, ContentReport::query()->count());

        $expired = Crypt::encryptString((string) now()->subSeconds((int) config('ftdsk.human_check.max_age_seconds') + 10)->getTimestamp());
        $this->asNewBrowser()->from(route('report'))
            ->post(route('report.store'), ['started' => $expired] + $reportPayload)
            ->assertRedirect(route('report'))
            ->assertSessionHasErrors('form');
        $this->assertSame(1, ContentReport::query()->count());

        // Per greitas pateikimas nesudegina žymės: palaukęs žmogus pateikia ta pačia forma.
        $fresh = HumanCheck::fields()['started'];
        $this->asNewBrowser()
            ->post(route('register.store'), [
                'email' => 'third@example.com',
                'slug' => 'third-photo',
                'terms' => '1',
                'started' => $fresh,
            ])
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('accounts', ['email' => 'third@example.com']);

        $this->travel((int) config('ftdsk.register.min_fill_seconds') + 1)->seconds();

        $this->asNewBrowser()
            ->post(route('register.store'), [
                'email' => 'third@example.com',
                'slug' => 'third-photo',
                'terms' => '1',
                'started' => $fresh,
            ])
            ->assertRedirect(route('register'));
        $this->assertDatabaseHas('accounts', ['email' => 'third@example.com']);
    }

    public function test_rate_limiters_enforce_exact_limits(): void
    {
        Queue::fake();

        $limiter = app(LoginMailLimiter::class);
        $maxLetters = (int) config('ftdsk.login.max_letters_per_email_and_network');

        for ($i = 0; $i < $maxLetters; $i++) {
            $this->assertTrue($limiter->attempt('a@example.com', '10.0.0.1'));
        }
        $this->assertFalse($limiter->attempt('a@example.com', '10.0.0.1'));

        $maxLoginIp = (int) config('ftdsk.login.max_requests_per_ip');

        for ($i = 0; $i < $maxLoginIp; $i++) {
            $this->asNewBrowser()
                ->withServerVariables(['REMOTE_ADDR' => '10.10.10.1'])
                ->post(route('login.send'), ['email' => 'a@example.com'])
                ->assertRedirect(route('login'));
        }

        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '10.10.10.1'])
            ->post(route('login.send'), ['email' => 'a@example.com'])
            ->assertSessionHasErrors('email');

        // Step-up ir administratoriaus prisijungimo ribos.
        $this->travelTo(now()->startOfMinute()->addSeconds(15));
        $secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
        $admin = $this->createAdmin('owner@example.lt');
        $admin->forceFill(['totp_secret' => $secret])->save();

        Route::middleware('web')->prefix('admin')->name('admin.')->group(function () {
            Route::middleware(AuthenticateAdmin::class)->group(function () {
                Route::post('/hardening/step-up', fn () => response('ok'))
                    ->middleware(AuthorizeAdminAction::for(AdminAction::IssueInvite))
                    ->name('hardening.step_up');
            });
        });
        Route::getRoutes()->refreshNameLookups();

        $totpCode = function (int $stepOffset = 0) use ($secret): string {
            $clock = new NativeClock;
            $totp = TOTP::createFromSecret($secret, clock: $clock);

            return $totp->at(now()->getTimestamp() + $stepOffset * 30);
        };

        $lockoutAfter = (int) config('ftdsk.admin.lockout_after_failures');

        for ($i = 0; $i < $lockoutAfter; $i++) {
            // Iš vieno IP – 5 bandymai per minutę: kad iki užrakto neatmestų minutinė riba, kas penktą palaukiame.
            if ($i > 0 && $i % (int) config('ftdsk.admin.login_attempts_per_minute') === 0) {
                $this->travel(61)->seconds();
            }

            $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
                ->post('/admin/login', ['email' => 'owner@example.lt', 'password' => 'wrong password!', 'code' => '000000'])
                ->assertSessionHasErrors('email');
        }

        $lastFailed = ActionLogEntry::query()->where('action', LoggedAction::LoginFailed)->latest('id')->first();
        $this->assertTrue(($lastFailed?->meta['locked'] ?? false) === true);

        // Po užrakto atmetamas net teisingas slaptažodis ir naujo LoginFailed įrašo nebėra.
        $countBefore = ActionLogEntry::query()->where('action', LoggedAction::LoginFailed)->count();
        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.1'])
            ->post('/admin/login', ['email' => 'owner@example.lt', 'password' => 'correct horse battery', 'code' => $totpCode()])
            ->assertSessionHasErrors('email');
        $this->assertGuest('admin');
        $this->assertSame($countBefore, ActionLogEntry::query()->where('action', LoggedAction::LoginFailed)->count());

        // Step-up riba: step_up_failures nesėkmių užrakina, kita užklausa su geru kodu atmetama.
        $adminTwo = $this->createAdmin('owner2@example.lt');
        $this->post('/admin/login', ['email' => 'owner2@example.lt', 'password' => 'correct horse battery', 'code' => $totpCode()])
            ->assertRedirect('/admin');
        $this->travel(30)->seconds();

        $stepLimit = (int) config('ftdsk.admin.step_up_failures');

        for ($i = 0; $i < $stepLimit; $i++) {
            $this->post(route('admin.hardening.step_up'), ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $lastStepUp = ActionLogEntry::query()->where('action', LoggedAction::StepUpFailed)->latest('id')->first();
        $this->assertTrue(($lastStepUp?->meta['locked'] ?? false) === true);

        $stepBefore = ActionLogEntry::query()->where('action', LoggedAction::StepUpFailed)->count();
        $this->post(route('admin.hardening.step_up'), ['code' => $totpCode()])->assertSessionHasErrors('code');
        $this->assertSame($stepBefore, ActionLogEntry::query()->where('action', LoggedAction::StepUpFailed)->count());
    }

    public function test_report_target_points_here_rejects_whitespace_credentials_and_ineligible_subdomains(): void
    {
        config(['app.url' => 'https://ftd.sk']);

        $this->assertTrue(ReportTarget::pointsHere('https://ftd.sk/jonas/vestuves'));
        $this->assertTrue(ReportTarget::pointsHere('https://www.ftd.sk/jonas/vestuves'));
        $this->assertTrue(ReportTarget::pointsHere('https://jonas.ftd.sk/vestuves'));

        $this->assertFalse(ReportTarget::pointsHere('https://ftd.sk/a https://evil.test'));
        $this->assertFalse(ReportTarget::pointsHere("https://ftd.sk/a\nhttps://evil.test"));
        $this->assertFalse(ReportTarget::pointsHere("https://ftd.sk/a\u{00A0}https://evil.test"));
        $this->assertFalse(ReportTarget::pointsHere("https://ftd.sk/a\u{3000}https://evil.test"));
        $this->assertFalse(ReportTarget::pointsHere('https://ftd.sk/a<https://evil.test'));
        $this->assertFalse(ReportTarget::pointsHere('javascript://ftd.sk/%0aalert(1)'));
        $this->assertFalse(ReportTarget::pointsHere('https://evil.test@ftd.sk/a'));
        $this->assertFalse(ReportTarget::pointsHere('https://admin.ftd.sk/a'));
        $this->assertFalse(ReportTarget::pointsHere('https://a.b.ftd.sk/a'));
    }

    public function test_invite_respects_lowered_account_max_devices(): void
    {
        $issued = $this->issueInvite();
        $device = $this->activateInvite($issued['token']);
        $account = $this->accountOf($device);

        $account->forceFill(['max_devices' => 1])->save();

        $this->asNewBrowser()
            ->get(route('invite.show', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.exhausted'));

        $this->asNewBrowser()
            ->post(route('invite.activate', ['token' => $issued['token']]))
            ->assertStatus(410)
            ->assertSee(__('ftdsk.invite.unusable.exhausted'));
    }

    public function test_login_and_invite_token_pages_forbid_caching_and_referrers(): void
    {
        $account = new Account(['plan' => Plan::Free]);
        $account->forceFill(['slug' => 'tomas', 'email' => 'tomas@example.com'])->save();

        $validLogin = Str::random(64);
        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($validLogin),
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);
        $expiredLogin = Str::random(64);
        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($expiredLogin),
            'expires_at' => Carbon::now()->subMinute(),
        ]);

        foreach ([
            [route('login.show', ['token' => $validLogin]), 200],
            [route('login.show', ['token' => 'unknown-token']), 404],
            [route('login.show', ['token' => $expiredLogin]), 410],
        ] as [$url, $status]) {
            $response = $this->asNewBrowser()->get($url)->assertStatus($status);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $response->assertHeader('Referrer-Policy', 'no-referrer');
        }

        $issued = $this->issueInvite();
        $expiredInvite = $this->issueInvite();
        $expiredInvite['invite']->forceFill(['expires_at' => Carbon::now()->subMinute()])->save();

        foreach ([
            [route('invite.show', ['token' => $issued['token']]), 200],
            [route('invite.show', ['token' => 'unknown-token']), 404],
            [route('invite.show', ['token' => $expiredInvite['token']]), 410],
        ] as [$url, $status]) {
            $response = $this->asNewBrowser()->get($url)->assertStatus($status);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $response->assertHeader('Referrer-Policy', 'no-referrer');
        }
    }
}
