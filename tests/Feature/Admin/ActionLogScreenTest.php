<?php

namespace Tests\Feature\Admin;

use App\Admin\PageSize;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * W1b: ekranas /admin/log ir peržiūrų view_* riba (D-205).
 */
class ActionLogScreenTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfMinute()->addSeconds(15));
    }

    public function test_without_login_the_log_sends_to_the_login_page(): void
    {
        $this->get('/admin/log')->assertRedirect('/admin/login');
    }

    public function test_the_log_shows_the_newest_entries_first_and_filters_by_action(): void
    {
        $admin = $this->createAdmin();
        $other = $this->createAdmin('help@example.lt', 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU');
        $log = app(ActionLog::class);
        $this->travel(-2)->minutes();
        $log->cli(LoggedAction::AdminCreated, $other, ['role' => 'support']);
        $this->travel(1)->minutes();
        $log->viewed($this->requestBy($admin, 'SecretBrowser/9.9'), LoggedAction::ViewAccount, $other);
        $this->travel(1)->minutes();
        $this->loginAsAdmin();

        $this->get('/admin/log')
            ->assertOk()
            ->assertSee(__('admin.log.title'))
            ->assertSee(__('admin.nav.log'))
            ->assertSeeInOrder(['<td>view_account</td>', '<td>admin_created</td>'], false)
            ->assertSee('<td>admin '.$admin->id.'</td>', false)
            ->assertSee('<td>admin '.$other->id.'</td>', false)
            ->assertSee('{"role":"support"}')
            ->assertSee('<td>10.1.1.1</td>', false)
            ->assertDontSee('SecretBrowser')
            ->assertDontSee($other->password_hash);

        $this->get('/admin/log?action=admin_created')
            ->assertOk()
            ->assertSee('<td>admin_created</td>', false)
            ->assertSee('<td>cli</td>', false)
            ->assertDontSee('<td>view_account</td>', false);

        // Nežinomas veiksmas ar sąrašas vietoj teksto – kaip be filtro, ne klaida.
        $this->get('/admin/log?action=nope')->assertOk()->assertSee('<td>view_account</td>', false);
        $this->get('/admin/log?action[]=login')->assertOk()->assertSee('<td>admin_created</td>', false);
    }

    public function test_the_log_is_paged_by_the_shared_page_size(): void
    {
        $this->createAdmin();
        foreach (range(1, PageSize::ROWS + 1) as $i) {
            app(ActionLog::class)->cli(LoggedAction::AdminDisabled);
        }
        $this->loginAsAdmin();

        $this->get('/admin/log')->assertOk()->assertSee(__('admin.table.next'));
        $this->get('/admin/log?page=2')->assertOk()->assertSee(__('admin.table.previous'))->assertSee('<td>admin_disabled</td>', false);
    }

    public function test_a_view_is_logged_at_most_once_an_hour_per_admin_and_target(): void
    {
        $admin = $this->createAdmin();
        $other = $this->createAdmin('help@example.lt', 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU');
        $log = app(ActionLog::class);

        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        // Ta pati pora administratorius + taikinys (D-205): kitas view_* per tą valandą nerašomas.
        $log->viewed($this->requestBy($admin), LoggedAction::ViewPhotos, $other);
        $log->viewed($this->requestBy($other), LoggedAction::ViewAccount, $other);
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $admin);
        $this->assertSame(3, ActionLogEntry::query()->count());

        $this->travel(59)->minutes();
        $log->viewed($this->requestBy($admin), LoggedAction::ViewPhotos, $other);
        $this->assertSame(3, ActionLogEntry::query()->count());

        $this->travel(2)->minutes();
        $log->viewed($this->requestBy($admin), LoggedAction::ViewPhotos, $other);
        $this->assertSame(4, ActionLogEntry::query()->count());

        $entry = ActionLogEntry::query()->where('actor_id', $admin->id)->where('action', 'view_photos')->sole();
        $this->assertSame('admin', $entry->target_type);
        $this->assertSame($other->id, $entry->target_id);
        $this->assertSame('10.1.1.1', $entry->ip);
    }

    public function test_a_view_is_refused_for_a_non_view_action(): void
    {
        $admin = $this->createAdmin();

        $this->expectExceptionMessage('Not a view action: login');

        app(ActionLog::class)->viewed($this->requestBy($admin), LoggedAction::Login, $admin);
    }

    public function test_a_view_is_refused_without_a_signed_in_admin(): void
    {
        $admin = $this->createAdmin();

        $this->expectExceptionMessage('A view is logged only for a signed-in admin.');

        app(ActionLog::class)->viewed(Request::create('/admin/accounts/x'), LoggedAction::ViewAccount, $admin);
    }

    public function test_a_view_is_refused_for_a_target_without_an_id(): void
    {
        $admin = $this->createAdmin();

        $this->expectExceptionMessage('A view needs a loaded target id');

        app(ActionLog::class)->viewed($this->requestBy($admin), LoggedAction::ViewAccount, Admin::query()->select(['email'])->firstOrFail());
    }

    public function test_view_actions_cannot_bypass_the_hourly_limit(): void
    {
        $admin = $this->createAdmin();

        try {
            app(ActionLog::class)->admin($this->requestBy($admin), $admin, LoggedAction::ViewAccount, $admin);
            $this->fail('a view went around viewed()');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('viewed()', $exception->getMessage());
        }

        $this->assertSame(0, ActionLogEntry::query()->count());
    }

    private function requestBy(Admin $admin, string $userAgent = 'TestBrowser/1.0'): Request
    {
        $request = Request::create('/admin/accounts/x', 'GET', server: ['REMOTE_ADDR' => '10.1.1.1', 'HTTP_USER_AGENT' => $userAgent]);
        $request->setUserResolver(fn (?string $guard = null): ?Admin => $guard === 'admin' ? $admin : null);

        return $request;
    }
}
