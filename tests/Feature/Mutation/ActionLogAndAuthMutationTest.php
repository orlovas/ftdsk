<?php

namespace Tests\Feature\Mutation;

use App\Enums\AdminAction;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Http\Middleware\AuthorizeAdminAction;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\DeviceSession;
use App\Services\ActionLog;
use App\Services\AdminTotp;
use App\Services\LoginLinkActivator;
use App\Services\Quota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Admin\CreatesAdmins;
use Tests\TestCase;

class ActionLogAndAuthMutationTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_action_log_viewed_cache_key_ttl_and_forget_on_exception(): void
    {
        config(['ftdsk.admin.view_log_every_minutes' => 5]);
        $admin = $this->createAdmin();
        $account = new Account(['plan' => Plan::Free]);
        $account->save();

        $request = Request::create('/admin/accounts/'.$account->id, 'GET');
        $request->setUserResolver(fn (?string $guard = null) => $guard === 'admin' ? $admin : null);

        $shouldFail = true;
        ActionLogEntry::creating(function () use (&$shouldFail): void {
            if ($shouldFail) {
                $shouldFail = false;

                throw new RuntimeException('db write failed');
            }
        });

        try {
            app(ActionLog::class)->viewed($request, LoggedAction::ViewAccount, $account);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('db write failed', $e->getMessage());
        }

        $key = 'action-log:view:'.$admin->getKey().':account:'.$account->getKey();
        $this->assertFalse(Cache::has($key));

        app(ActionLog::class)->viewed($request, LoggedAction::ViewAccount, $account);
        $this->assertSame(1, ActionLogEntry::query()->count());
        $this->assertTrue(Cache::get($key));

        // Po 301 s (5 min = 300 s, o 61*5 = 305 s) riba jau baigėsi.
        $this->travel(301)->seconds();
        app(ActionLog::class)->viewed($request, LoggedAction::ViewAccount, $account);
        $this->assertSame(2, ActionLogEntry::query()->count());
    }

    public function test_action_log_record_and_meta_validation_boundaries(): void
    {
        $log = app(ActionLog::class);

        try {
            $log->cli(LoggedAction::ViewAccount);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('View actions are logged through viewed(): view_account', $e->getMessage());
        }

        try {
            $log->cli(LoggedAction::InviteIssued, null, ['secret' => 'x']);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('action_log meta is not allowed: secret', $e->getMessage());
        }

        $invalidMeta = [
            ['plan' => 'bogus'],
            ['plan' => Plan::Plus->value, 'valid_days' => 0],
            ['valid_days' => -1],
            ['valid_days' => '5'],
            ['plan_until' => 'bad'],
            ['plan_until' => 'x2027-01-01'],
            ['plan_until' => '2027-01-01x'],
            ['plan_until' => 123],
            ['quota_bytes' => 0],
            ['quota_bytes' => '10'],
            ['max_file_bytes' => 0],
            ['max_devices' => 0],
            ['report_id' => 'not-a-ulid'],
        ];

        foreach ($invalidMeta as $meta) {
            $this->assertThrows(fn () => $log->cli(LoggedAction::InviteIssued, null, $meta), InvalidArgumentException::class);
        }

        $log->cli(LoggedAction::InviteIssued, null, [
            'plan' => Plan::Free->value,
            'valid_days' => 1,
            'plan_until' => null,
            'quota_bytes' => null,
            'max_file_bytes' => 1,
            'max_devices' => 1,
            'report_id' => (string) Str::ulid(),
        ]);
        $log->cli(LoggedAction::AccountTermsChanged, null, [
            'plan_until' => '2027-01-01',
            'quota_bytes' => 1,
        ]);

        $this->assertSame(2, ActionLogEntry::query()->count());
    }

    public function test_authorize_admin_action_requires_admin_and_uses_exact_key_and_decay(): void
    {
        $middleware = app(AuthorizeAdminAction::class);

        $unauthenticated = Request::create('/admin/test', 'POST');
        try {
            $middleware->handle($unauthenticated, fn (): Response => new Response('ok'), AdminAction::IssueInvite->value);
            $this->fail('Expected LogicException');
        } catch (LogicException $e) {
            $this->assertSame('AuthorizeAdminAction runs only after AuthenticateAdmin.', $e->getMessage());
        }

        $admin = $this->createAdmin('stepup@example.lt');
        $admin->role = AdminRole::Owner;
        $admin->save();

        config(['ftdsk.admin.step_up_lockout_minutes' => 2]);
        $key = 'admin-step-up:'.$admin->getKey();
        RateLimiter::clear($key);

        $badRequest = Request::create('/admin/test', 'POST', ['code' => '000000']);
        $badRequest->setUserResolver(fn (?string $guard = null) => $guard === 'admin' ? $admin : null);

        try {
            $middleware->handle($badRequest, fn (): Response => new Response('ok'), AdminAction::IssueInvite->value);
            $this->fail('Expected ValidationException');
        } catch (ValidationException) {
        }

        $this->assertSame(1, RateLimiter::attempts($key));

        $this->travel(119)->seconds();
        $this->assertSame(1, RateLimiter::attempts($key));

        $this->travel(2)->seconds();
        $this->assertSame(0, RateLimiter::attempts($key));

        $this->assertInstanceOf(AdminTotp::class, app(AdminTotp::class));
    }

    public function test_login_link_activator_quota_zero_and_account_normalize_email(): void
    {
        config(['ftdsk.device.max_per_account' => 3]);
        $account = new Account(['plan' => Plan::Free]);
        $account->forceFill(['bytes_originals' => 999_999_999_999])->save();
        DeviceSession::open($account, null, 'ua1');
        DeviceSession::open($account, null, 'ua2');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $replaced = app(LoginLinkActivator::class)->devicesToReplace($account);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(0, $replaced);
        $this->assertSame(1, $queries);

        app(Quota::class)->assertFits($account, 0);
        $this->assertSame('user@example.com', Account::normalizeEmail('  User@Example.COM  '));
    }
}
