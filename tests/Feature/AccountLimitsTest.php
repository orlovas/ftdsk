<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Album;
use App\Services\LoginLinkActivator;
use App\Services\Quota;
use App\Support\Limits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * LIM1 (D-326): ribas sako Limits – tarifo skaičiai iš config, o paskyros stulpelis (jei užpildytas) juos pakeičia.
 */
class AccountLimitsTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    public function test_a_plain_account_gets_its_tariffs_numbers(): void
    {
        config(['ftdsk.quota.free_bytes' => 100 * self::MB, 'ftdsk.quota.free_tolerance_bytes' => 10 * self::MB]);
        config(['ftdsk.upload.max_file_bytes' => 7 * self::MB, 'ftdsk.device.max_per_account' => 4, 'ftdsk.device.max_per_account_plus' => 40]);

        $free = Limits::for($this->account(Plan::Free));
        $plus = Limits::for($this->account(Plan::Plus));

        $this->assertSame(110 * self::MB, $free->quotaBytes(), 'Free: riba su paklaida.');
        $this->assertSame(100 * self::MB, $free->quotaShownBytes(), 'Free: žmogui rodoma be paklaidos.');
        $this->assertSame(200 * self::MB, $free->storedBytes(), 'Free: kartu su šiukšline – dvigubai.');
        $this->assertNull($plus->storedBytes());
        $this->assertNull($plus->quotaBytes());
        $this->assertNull($plus->quotaShownBytes());
        foreach ([$free, $plus] as $limits) {
            $this->assertSame(7 * self::MB, $limits->maxFileBytes());
        }
        // D-299: Free – iki 3 (čia 4), ftdsk+ – „neribojamas“ su technine riba (Sergej, 2026-12-21).
        $this->assertSame(4, $free->maxDevices());
        $this->assertSame(40, $plus->maxDevices());
    }

    public function test_for_plan_matches_a_plain_account_of_that_plan(): void
    {
        $limits = Limits::forPlan(Plan::Free);
        $plain = Limits::for($this->account(Plan::Free));

        $this->assertEquals($plain, $limits);
    }

    public function test_the_accounts_own_values_replace_the_tariffs_exactly(): void
    {
        $account = $this->account(Plan::Free, ['quota_bytes' => 50 * self::MB, 'max_file_bytes' => 3 * self::MB, 'max_devices' => 9]);

        $limits = Limits::for($account);

        $this->assertSame(50 * self::MB, $limits->quotaBytes(), 'Sutarta riba – be paklaidos.');
        $this->assertSame(50 * self::MB, $limits->quotaShownBytes());
        $this->assertSame(100 * self::MB, $limits->storedBytes());
        $this->assertSame(3 * self::MB, $limits->maxFileBytes());
        $this->assertSame(9, $limits->maxDevices());
    }

    public function test_a_value_set_on_a_plus_account_limits_it_while_the_others_stay_the_tariffs(): void
    {
        $limits = Limits::for($this->account(Plan::Plus, ['quota_bytes' => 5 * self::MB]));

        $this->assertSame(5 * self::MB, $limits->quotaBytes());
        $this->assertNull($limits->storedBytes(), 'Riba kartu su šiukšline – tik Free.');
        $this->assertSame((int) config('ftdsk.upload.max_file_bytes'), $limits->maxFileBytes());
    }

    public function test_the_quota_check_uses_the_accounts_own_limit(): void
    {
        $account = $this->account(Plan::Free, ['quota_bytes' => 10 * self::MB]);
        $quota = new Quota;

        $quota->assertFits($account, 10 * self::MB);
        $this->assertSame(10 * self::MB, $quota->limitBytes($account));
        $this->assertSame(10 * self::MB, $quota->shownLimitBytes($account));

        $this->expectException(QuotaExceeded::class);
        $quota->assertFits($account, 10 * self::MB + 1);
    }

    public function test_the_file_size_check_uses_the_accounts_own_limit(): void
    {
        $device = $this->signIn();
        $this->accountOf($device)->forceFill(['max_file_bytes' => 2 * self::MB])->save();
        $albumId = $this->asDevice($device)->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])->assertCreated()->json('id');
        $album = Album::query()->findOrFail($albumId);

        $this->asDevice($device)
            ->postJson(route('app.albums.uploads.plan', ['album' => $album->id]), ['files' => [
                ['name' => 'maza.jpg', 'size' => 2 * self::MB],
                ['name' => 'didele.jpg', 'size' => 2 * self::MB + 1],
            ]])
            ->assertOk()
            ->assertJsonPath('files.0.status', 'upload')
            ->assertJsonPath('files.1.status', 'rejected')
            ->assertJsonPath('files.1.reason', 'size');

        // Ekranas rodo tą pačią ribą: tekste megabaitai, scenarijui skirtoje konfigūracijoje – baitai.
        $screen = $this->asDevice($device)->get(route('app.albums.show', ['album' => $album->id]))->assertOk();
        $this->assertStringContainsString('"maxFileBytes":'.(2 * self::MB), (string) $screen->getContent());
        $screen->assertSee(__('ftdsk.upload.hint', ['mb' => 2]));
    }

    public function test_the_device_limit_uses_the_accounts_own_value(): void
    {
        $device = $this->signIn();
        $account = $this->accountOf($device);
        $account->forceFill(['max_devices' => 1])->save();

        $replaced = app(LoginLinkActivator::class)->devicesToReplace($account->refresh());

        $this->assertCount(1, $replaced, 'Vienas įrenginys jau yra, riba 1: naujam vietos nėra.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function account(Plan $plan, array $attributes = []): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->forceFill($attributes);
        $account->save();

        return $account;
    }
}
