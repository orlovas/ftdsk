<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Įrenginys, kuriuo nesinaudota ilgiau nei ftdsk.device.idle_days, administratoriaus ekranuose nelaikomas veikiančiu.
 */
class AdminIdleDevicesTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    public function test_an_idle_device_is_not_counted_and_is_marked_on_the_account_page(): void
    {
        $this->travelTo('2026-12-03 10:00:00');
        $account = $this->account('jonas');
        $invite = $this->invite($account);
        $this->device($account, $invite, lastSeen: '2026-12-01 10:00:00');
        $this->device($account, $invite, lastSeen: '2026-12-02 10:00:00');
        $this->device($account, $invite, lastSeen: '2026-05-01 10:00:00')->forceFill(['created_at' => '2026-04-01 10:00:00'])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')->assertOk()->assertSeeInOrder(['jonas', '0.00', '0', '2', '2026-12-02 12:00']);
        $this->get('/admin/accounts/'.$account->id)->assertOk()
            ->assertSeeInOrder(['0.00', '0', '2', '2026-12-02 12:00'])
            ->assertSee(__('admin.account.device.idle'));
        $this->get('/admin/invites')->assertOk()->assertSee('2 / 5');
    }
}
