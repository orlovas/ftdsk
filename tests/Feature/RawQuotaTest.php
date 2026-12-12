<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\Quota;
use App\Support\Limits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * RAW kvota (D-352): tik ftdsk+, atskira nuo nuotraukų, sutarta paskyros riba pakeičia tarifo (kaip D-326).
 */
class RawQuotaTest extends TestCase
{
    use RefreshDatabase;

    private const MB = 1024 * 1024;

    public function test_only_plus_has_a_raw_quota(): void
    {
        config(['ftdsk.raw.quota_bytes' => 500 * self::MB]);

        $this->assertSame(0, Limits::for($this->account(Plan::Free))->rawQuotaBytes());
        $this->assertSame(500 * self::MB, Limits::for($this->account(Plan::Plus))->rawQuotaBytes());
    }

    public function test_the_tariff_quota_is_one_terabyte(): void
    {
        $this->assertSame(1024 ** 4, Limits::forPlan(Plan::Plus)->rawQuotaBytes());
    }

    public function test_the_accounts_own_raw_quota_replaces_the_tariffs_but_only_on_plus(): void
    {
        $this->assertSame(7 * self::MB, Limits::for($this->account(Plan::Plus, ['raw_quota_bytes' => 7 * self::MB]))->rawQuotaBytes());
        $this->assertSame(0, Limits::for($this->account(Plan::Free, ['raw_quota_bytes' => 7 * self::MB]))->rawQuotaBytes());
    }

    public function test_an_expired_plus_has_none(): void
    {
        $account = $this->account(Plan::Plus, ['plan_until' => now()->subMinute()]);

        $this->assertSame(0, Limits::for($account)->rawQuotaBytes());
    }

    public function test_used_bytes_count_the_live_files_of_this_account_and_nothing_else(): void
    {
        $account = $this->account(Plan::Plus);
        $other = $this->account(Plan::Plus);
        $album = $this->album($account);

        $this->raw($album, declared: 10 * self::MB);                                        // dar keliama
        $this->raw($album, declared: 9 * self::MB, attributes: ['bytes' => 5 * self::MB]);  // priimta: skaičiuojamas tikras dydis
        $this->raw($album, declared: 30 * self::MB, attributes: ['deleted_at' => now()]);   // šiukšlinėje
        $this->raw($this->album($other), declared: 40 * self::MB);

        $this->assertSame(15 * self::MB, (new Quota)->rawUsedBytes($account));
        $this->assertSame(0, (new Quota)->usedBytes($account), 'RAW į nuotraukų kvotą neįeina.');
    }

    public function test_the_raw_quota_is_checked_to_the_byte(): void
    {
        $account = $this->account(Plan::Plus, ['raw_quota_bytes' => 10 * self::MB]);
        $this->raw($this->album($account), declared: 4 * self::MB);
        $quota = new Quota;

        $quota->assertRawFits($account, 6 * self::MB);

        $this->expectException(QuotaExceeded::class);
        $quota->assertRawFits($account, 6 * self::MB + 1);
    }

    public function test_resuming_a_started_upload_passes_even_over_the_quota(): void
    {
        // Riba sumažinta po to, kai failai jau pradėti kelti: nauja vieta neprašoma, todėl juos užbaigti galima.
        $account = $this->account(Plan::Plus, ['raw_quota_bytes' => self::MB]);
        $this->raw($this->album($account), declared: 4 * self::MB);

        (new Quota)->assertRawFits($account, 0);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function account(Plan $plan, array $attributes = []): Account
    {
        $account = new Account(['plan' => $plan]);
        $account->forceFill($attributes + ['slug' => 'raw-'.Str::lower(Str::random(8)), 'bytes_originals' => 0])->save();

        return $account;
    }

    private function album(Account $account): Album
    {
        return Album::query()->create(['account_id' => $account->id, 'slug' => 'a-'.Str::lower(Str::random(8)), 'title' => 'RAW']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function raw(Album $album, int $declared, array $attributes = []): void
    {
        $id = strtolower((string) Str::ulid());

        (new RawFile)->forceFill($attributes + [
            'id' => $id,
            'album_id' => $album->id,
            'original_key' => RawFile::originalKey($album, $id),
            'original_name' => 'IMG_0001.CR3',
            'bytes_declared' => $declared,
            'upload_expires_at' => now()->addHour(),
        ])->save();
    }
}
