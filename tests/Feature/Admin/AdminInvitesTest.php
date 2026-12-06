<?php

namespace Tests\Feature\Admin;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\Invite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * C1: kvietimų ekranas – tik skaitymas, būsena iš Invite::status(), užimti įrenginiai iš withCount,
 * be žetono maišos, naujausi viršuje, puslapiavimas po 50.
 */
class AdminInvitesTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_without_login_invites_send_to_the_login_page(): void
    {
        $this->get('/admin/invites')->assertRedirect('/admin/login');
    }

    public function test_the_row_shows_account_plan_status_devices_and_times(): void
    {
        $account = $this->account('jonas');
        $invite = $this->invite($account, maxDevices: 5);
        $invite->forceFill(['created_at' => '2026-11-30 09:00:00'])->save();
        $this->device($account, $invite);
        $this->device($account, $invite, revoked: true);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/invites')
            ->assertOk()
            ->assertSeeInOrder([
                'jonas',
                'free',
                'active',
                '1 / 5',
                '2026-12-15 12:00',
                '2026-11-30 11:00',
            ]);
    }

    public function test_the_status_comes_from_invite_status(): void
    {
        // expired: galiojimas baigėsi.
        $expired = $this->invite($this->account('senas'));
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        // exhausted: visos vietos užimtos neatšauktais įrenginiais.
        $fullAccount = $this->account('pilnas');
        $full = $this->invite($fullAccount, maxDevices: 1);
        $this->device($fullAccount, $full);

        // email_login: prie paskyros prisijungta el. paštu (įrenginys be pakvietimo).
        $emailAccount = $this->account('pastu');
        $this->invite($emailAccount);
        $this->device($emailAccount);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/invites')
            ->assertOk()
            ->assertSee('expired')
            ->assertSee('exhausted')
            ->assertSee('email_login');
    }

    public function test_an_invite_without_an_account_shows_the_dash(): void
    {
        $invite = new Invite;
        $invite->token_hash = hash('sha256', 'test-'.Str::random(16));
        $invite->plan = Plan::Plus;
        $invite->max_devices = 3;
        $invite->expires_at = '2026-12-15 10:00:00';
        $invite->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/invites')
            ->assertOk()
            ->assertSeeInOrder([__('admin.none'), 'plus', 'active', '0 / 3']);
    }

    public function test_newest_invites_come_first(): void
    {
        $account = $this->account('jonas');
        $old = $this->invite($account);
        $old->forceFill(['created_at' => now()->subDay()])->save();
        $new = $this->invite($account);
        $new->forceFill(['created_at' => now()])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        // Naujesnis viršuje: jo galiojimo laikas skiriasi nuo senojo.
        $new->forceFill(['expires_at' => '2026-12-20 10:00:00'])->save();
        $this->get('/admin/invites')
            ->assertOk()
            ->assertSeeInOrder(['2026-12-20 12:00', '2026-12-15 12:00']);
    }

    public function test_the_list_is_paginated_by_fifty(): void
    {
        $account = $this->account('jonas');
        foreach (range(1, 51) as $number) {
            $invite = $this->invite($account);
            // Kiekvienas kvietimas – sava sukūrimo minutė: eilutės atskiriamos laiku, ne data.
            $invite->forceFill(['created_at' => '2026-11-01 00:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).':00'])->save();
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/invites')
            ->assertOk()
            ->assertSee('2026-11-01 02:51')
            ->assertDontSee('2026-11-01 02:01')
            ->assertSee('href="'.route('admin.invites').'?page=2"', false);

        $this->get('/admin/invites?page=2')->assertOk()->assertSee('2026-11-01 02:01');
    }

    public function test_an_empty_list_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/invites')->assertOk()->assertSee(__('admin.table.empty'));
    }

    public function test_the_page_never_shows_the_invite_token(): void
    {
        $account = $this->account('jonas');
        $invite = $this->invite($account);
        $invite->forceFill(['token_hash' => 'slaptas-invite-hash'])->save();
        $device = $this->device($account, $invite);
        $device->forceFill(['token_hash' => 'slaptas-device-hash'])->save();

        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/invites')->assertOk();
        $response->assertDontSee('slaptas-invite-hash');
        $response->assertDontSee('slaptas-device-hash');
        $response->assertDontSee($admin->password_hash);
    }

    private function account(string $slug): Account
    {
        $account = new Account;
        $account->slug = $slug;
        $account->email = $slug.'@example.lt';
        $account->plan = Plan::Free;
        $account->save();

        return $account;
    }

    private function invite(Account $account, int $maxDevices = 5): Invite
    {
        $invite = new Invite;
        $invite->token_hash = hash('sha256', 'test-'.Str::random(16));
        $invite->plan = Plan::Free;
        $invite->account_id = $account->id;
        $invite->max_devices = $maxDevices;
        $invite->expires_at = '2026-12-15 10:00:00';
        $invite->save();

        return $invite;
    }

    private function device(Account $account, ?Invite $invite = null, bool $revoked = false): DeviceSession
    {
        $device = new DeviceSession;
        $device->account_id = $account->id;
        $device->invite_id = $invite?->id;
        $device->token_hash = hash('sha256', 'test-'.Str::random(16));
        $device->user_agent = 'TestBrowser/1.0';
        $device->last_seen_at = '2026-12-01 10:00:00';
        if ($revoked) {
            $device->revoked_at = '2026-12-01 11:00:00';
        }
        $device->save();

        return $device;
    }
}
