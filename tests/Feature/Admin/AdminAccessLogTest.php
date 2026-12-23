<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminAction;
use App\Enums\AdminRole;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Atmestas administratoriaus rašymo veiksmas – programos žurnale: įvykio vardas, administratoriaus id ir veiksmas.
 */
class AdminAccessLogTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', AuthenticateAdmin::class, AuthorizeAdminAction::for(AdminAction::IssueInvite)])
            ->post('/admin/access-log-test/issue', fn () => response('done'));
    }

    public function test_a_role_refusal_is_logged(): void
    {
        $support = $this->createAdmin();
        $support->role = AdminRole::Support;
        $support->save();
        $this->loginAsAdmin()->assertRedirect('/admin');
        Log::spy();

        $this->post('/admin/access-log-test/issue', ['code' => '000000'])->assertForbidden();

        Log::shouldHaveReceived('warning')
            ->with('access.admin_role_refused', ['admin' => $support->getKey(), 'action' => AdminAction::IssueInvite->value])->once();
    }

    public function test_a_wrong_code_and_the_limit_are_logged(): void
    {
        config(['ftdsk.admin.step_up_failures' => 1]);
        $admin = $this->createAdmin();
        $this->loginAsAdmin()->assertRedirect('/admin');
        Log::spy();

        $this->post('/admin/access-log-test/issue', ['code' => ''])->assertSessionHasErrors('code');
        $this->post('/admin/access-log-test/issue', ['code' => ''])->assertSessionHasErrors('code');

        Log::shouldHaveReceived('warning')
            ->with('access.admin_code_refused', ['admin' => $admin->getKey(), 'action' => AdminAction::IssueInvite->value])->twice();
    }
}
