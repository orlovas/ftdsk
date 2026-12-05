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
use LogicException;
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
        $this->travel(-1)->minutes();
        app(ActionLog::class)->cli(LoggedAction::AdminCreated, $admin, ['role' => 'owner']);
        $this->travel(1)->minutes();
        $this->loginAsAdmin();

        $this->get('/admin/log')
            ->assertOk()
            ->assertSee(__('admin.log.title'))
            ->assertSee(__('admin.nav.log'))
            ->assertSeeInOrder(['<td>login</td>', '<td>admin_created</td>'], false)
            ->assertSee('admin '.$admin->id)
            ->assertSee('{"role":"owner"}')
            ->assertSee('10.9.9.9');

        $this->get('/admin/log?action=admin_created')
            ->assertOk()
            ->assertSee('cli')
            ->assertDontSee('<td>login</td>', false);

        // Nežinomas veiksmas – kaip be filtro, ne klaida.
        $this->get('/admin/log?action=nope')->assertOk()->assertSee('<td>login</td>', false);
    }

    public function test_the_log_is_paged_by_the_shared_page_size(): void
    {
        $this->createAdmin();
        foreach (range(1, PageSize::ROWS) as $i) {
            app(ActionLog::class)->cli(LoggedAction::AdminDisabled);
        }
        $this->loginAsAdmin();

        $this->get('/admin/log')->assertOk()->assertSee(__('admin.table.next'));
        $this->get('/admin/log?page=2')->assertOk()->assertSee(__('admin.table.previous'));
    }

    public function test_a_view_is_logged_at_most_once_an_hour_per_admin_action_and_target(): void
    {
        $admin = $this->createAdmin();
        $other = $this->createAdmin('help@example.lt', 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU');
        $log = app(ActionLog::class);

        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        $log->viewed($this->requestBy($admin), LoggedAction::ViewPhotos, $other);
        $log->viewed($this->requestBy($other), LoggedAction::ViewAccount, $other);
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $admin);
        $this->assertSame(4, ActionLogEntry::query()->count());

        $this->travel(59)->minutes();
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        $this->assertSame(4, ActionLogEntry::query()->count());

        $this->travel(2)->minutes();
        $log->viewed($this->requestBy($admin), LoggedAction::ViewAccount, $other);
        $this->assertSame(5, ActionLogEntry::query()->count());

        $entry = ActionLogEntry::query()->where('actor_id', $admin->id)->where('action', 'view_photos')->sole();
        $this->assertSame('admin', $entry->target_type);
        $this->assertSame($other->id, $entry->target_id);
        $this->assertSame('10.1.1.1', $entry->ip);
    }

    public function test_only_view_actions_by_a_signed_in_admin_are_accepted(): void
    {
        $admin = $this->createAdmin();

        $this->expectException(LogicException::class);

        try {
            app(ActionLog::class)->viewed($this->requestBy($admin), LoggedAction::Login, $admin);
            $this->fail('a non-view action was accepted');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        app(ActionLog::class)->viewed(Request::create('/admin/accounts/x'), LoggedAction::ViewAccount, $admin);
    }

    private function requestBy(Admin $admin): Request
    {
        $request = Request::create('/admin/accounts/x', 'GET', server: ['REMOTE_ADDR' => '10.1.1.1']);
        $request->setUserResolver(fn (?string $guard = null): ?Admin => $guard === 'admin' ? $admin : null);

        return $request;
    }
}
