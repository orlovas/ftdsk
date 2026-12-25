<?php

namespace Tests\Feature\Admin;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\ActionLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * C1: paskyrų sąrašas ir vienos paskyros ekranas – tik skaitymas, skaičiai be užklausimų cikle,
 * peržiūra įrašoma vieną kartą per valandą (D-205), be maišų ir objektų raktų.
 */
class AdminAccountsTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    public function test_without_login_accounts_send_to_the_login_page(): void
    {
        $this->get('/admin/accounts')->assertRedirect('/admin/login');
        $this->get('/admin/accounts/'.Str::ulid())->assertRedirect('/admin/login');
    }

    public function test_the_list_shows_slug_email_plan_size_counts_and_last_visit(): void
    {
        // Įrenginio datos įrašytos ranka, o galiojimas priklauso nuo šiandienos.
        $this->travelTo('2026-12-03 10:00:00');
        $account = $this->account('jonas');
        $account->forceFill(['plan' => Plan::Plus, 'bytes_originals' => (int) (3.5 * 1024 ** 3)])->save();
        $this->album($account, 'Vestuvės');
        $this->album($account, 'Krikštynos');
        $this->device($account, lastSeen: '2026-12-01 10:00:00');
        // Paskutinis apsilankymas – max iš visų įrenginių, įskaitant atšauktą (brifo C1).
        $this->device($account, lastSeen: '2026-12-02 10:00:00', revoked: true);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')
            ->assertOk()
            ->assertSeeInOrder([
                'jonas',
                'jonas@example.lt',
                'plus',
                '3.50',
                '2',
                '1',
                '2026-12-02 12:00',
            ])
            ->assertSee('href="'.route('admin.accounts.show', $account).'"', false);
    }

    public function test_an_account_without_activity_shows_zero_size_and_dashes(): void
    {
        $this->account('tyli');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')
            ->assertOk()
            ->assertSeeInOrder(['tyli', '0.00', '0', '0', __('admin.table.none')]);
    }

    public function test_newest_accounts_come_first(): void
    {
        $old = $this->account('senas');
        $old->forceFill(['created_at' => now()->subDay()])->save();
        $this->account('naujas');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')->assertOk()->assertSeeInOrder(['naujas', 'senas']);
    }

    public function test_the_list_is_paginated_by_fifty(): void
    {
        foreach (range(1, 51) as $number) {
            $account = $this->account('paskyra'.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
            $account->forceFill(['created_at' => now()->subMinutes(60 - $number)])->save();
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')
            ->assertOk()
            ->assertSee('paskyra51')
            ->assertDontSee('paskyra01')
            ->assertSee('href="'.route('admin.accounts').'?page=2"', false);

        $this->get('/admin/accounts?page=2')->assertOk()->assertSee('paskyra01')->assertDontSee('paskyra51');
    }

    public function test_an_empty_list_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts')->assertOk()->assertSee(__('admin.table.empty'));
    }

    public function test_the_account_page_shows_fields_albums_invites_and_devices(): void
    {
        $this->freezeBeforeInviteExpiry();
        $account = $this->account('jonas');
        $account->forceFill(['bytes_originals' => 1024 ** 3])->save();
        $album = $this->album($account, 'Vestuvės');
        $this->photo($album, PhotoStatus::Ready, archived: true);
        $invite = $this->invite($account, maxDevices: 5);
        $this->device($account, $invite, '2026-12-01 10:00:00');
        $this->device($account, $invite, '2026-11-30 09:00:00', revoked: true);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertSeeInOrder([
                'jonas',
                'jonas@example.lt',
                'free',
                '1.00',
                '2026-12-01 12:00',
            ])
            // Albumai – kaip C2: tie patys būsenų žodžiai ir skaičiai.
            ->assertSee('Vestuvės')
            ->assertSee(__('ftdsk.status.two_copies'))
            ->assertSee(__('ftdsk.status.ready').' 1')
            // Kvietimai ir įrenginiai.
            ->assertSee('active')
            ->assertSee('1 / 5')
            ->assertSee('TestBrowser/1.0')
            ->assertSee('2026-11-30 11:00')
            ->assertSee(__('admin.account.devices'));
    }

    public function test_the_account_page_sees_an_account_waiting_for_the_renewal_charge_as_plus(): void
    {
        $account = $this->account('laukia');
        $account->forceFill([
            'plan' => Plan::Plus, 'plan_until' => now()->subHour(), 'stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active',
        ])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertViewHas('effectiveLimits', fn (array $limits): bool => $limits['plan'] === 'plus');
    }

    public function test_the_account_page_logs_one_view_per_hour(): void
    {
        $account = $this->account('jonas');
        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts/'.$account->id)->assertOk();
        $this->get('/admin/accounts/'.$account->id)->assertOk();

        $entries = ActionLogEntry::query()->where('action', 'view_account')->get();
        $this->assertCount(1, $entries);
        $this->assertSame($account->id, $entries->sole()->target_id);
        $this->assertSame('account', $entries->sole()->target_type);
        $this->assertSame($admin->id, $entries->sole()->actor_id);
    }

    public function test_an_unknown_account_is_not_found_and_not_logged(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/accounts/'.Str::ulid())->assertNotFound();
        $this->assertSame(0, ActionLogEntry::query()->where('action', 'view_account')->count());
    }

    public function test_the_pages_never_show_secret_column_values(): void
    {
        $account = $this->account('jonas');
        $album = $this->album($account, 'Su slaptažodžiu');
        $album->forceFill([
            'password_hash' => 'slaptas-password-hash',
            'temp_password_hash' => 'slaptas-temp-password-hash',
        ])->save();
        $invite = $this->invite($account);
        $invite->forceFill(['token_hash' => 'slaptas-invite-hash'])->save();
        $device = $this->device($account, $invite);
        $device->forceFill(['token_hash' => 'slaptas-device-hash'])->save();
        $photo = $this->photo($album, PhotoStatus::Ready);

        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        foreach (['/admin/accounts', '/admin/accounts/'.$account->id] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertDontSee('slaptas-password-hash');
            $response->assertDontSee('slaptas-temp-password-hash');
            $response->assertDontSee('slaptas-invite-hash');
            $response->assertDontSee('slaptas-device-hash');
            $response->assertDontSee($admin->password_hash);
            $response->assertDontSee($photo->original_key);
        }
    }

    public function test_the_account_page_paginates_invites_separately_from_albums(): void
    {
        $account = $this->account('jonas');
        foreach (range(1, 51) as $number) {
            $invite = $this->invite($account);
            // Kiekvienas kvietimas – sava sukūrimo minutė: eilutės atskiriamos laiku.
            $invite->forceFill(['created_at' => '2026-11-01 00:'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).':00'])->save();
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        // Kvietimų puslapiavimas savo vardu: albumų ?page= jo nekeičia.
        $this->get('/admin/accounts/'.$account->id)
            ->assertOk()
            ->assertSee('2026-11-01 02:51')
            ->assertDontSee('2026-11-01 02:01')
            ->assertSee('invites_page=2', false);

        $this->get('/admin/accounts/'.$account->id.'?invites_page=2')
            ->assertOk()
            ->assertSee('2026-11-01 02:01')
            ->assertDontSee('2026-11-01 02:51');
    }
}
