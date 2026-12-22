<?php

namespace Tests\Feature;

use App\Enums\ExportReason;
use App\Exceptions\ExportRefused;
use App\Models\Account;
use App\Models\AccountExport;
use App\Services\AccountExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Visų albumų eksporto prašymai (D-450…D-452, ToS 7.4): kada naujas pradedamas ir kada ne.
 */
class AccountExportsTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    private AccountExports $exports;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->accountOf($this->signIn());
        $this->exports = app(AccountExports::class);
        $this->travelTo('2027-04-01 10:00:00');
    }

    public function test_a_request_starts_one_export_that_is_not_ready_yet(): void
    {
        $export = $this->exports->request($this->account, ExportReason::Regular)->refresh();

        $this->assertSame($this->account->id, $export->account_id);
        $this->assertSame(ExportReason::Regular, $export->reason);
        $this->assertSame('2027-04-01 10:00:00', $export->requested_at->format('Y-m-d H:i:s'));
        $this->assertNull($export->ready_at);
        $this->assertNull($export->expires_at);
        $this->assertNull($export->manifest_key);
    }

    public function test_the_photographer_waits_for_any_pending_export(): void
    {
        $this->exports->request($this->account, ExportReason::Closure);

        $this->assertRefused(ExportReason::Regular, null);
    }

    public function test_a_pending_export_never_stops_the_operator_from_starting_another_kind(): void
    {
        // Užstrigęs prašymas neturi atimti ToS 7.4 teisės nutraukiant sutartį.
        $this->exports->request($this->account, ExportReason::Regular);
        $this->exports->request($this->account, ExportReason::Closure);
        $this->exports->request($this->account, ExportReason::Termination);

        $this->assertRefused(ExportReason::Closure, null);
        $this->assertSame(3, AccountExport::query()->count());
    }

    public function test_the_photographer_may_ask_again_after_thirty_days(): void
    {
        $this->finished(ExportReason::Regular);

        $this->travelTo('2027-05-01 09:59:59');
        $this->assertRefused(ExportReason::Regular, '2027-05-01 10:00:00');

        $this->travelTo('2027-05-01 10:00:00');
        $this->assertNull($this->exports->nextRegularAt($this->account));
        $this->exports->request($this->account, ExportReason::Regular);

        $this->assertSame(2, AccountExport::query()->count());
    }

    public function test_the_operator_is_not_limited_and_does_not_use_up_the_photographers_turn(): void
    {
        $this->finished(ExportReason::Regular);
        $this->finished(ExportReason::Closure);
        $this->finished(ExportReason::Termination);

        $this->travelTo('2027-05-01 10:00:00');
        $this->finished(ExportReason::Closure);
        $this->exports->request($this->account, ExportReason::Regular);

        $this->assertSame(5, AccountExport::query()->count());
    }

    public function test_another_account_has_its_own_turn(): void
    {
        $this->finished(ExportReason::Regular);
        $other = $this->accountOf($this->signIn());

        $this->assertNull($this->exports->nextRegularAt($other));
        $this->assertNull($this->exports->latest($other));
        $this->assertSame($other->id, $this->exports->request($other, ExportReason::Regular)->account_id);
    }

    public function test_the_table_goes_away_on_rollback(): void
    {
        $migration = require database_path('migrations/2026_12_22_100000_create_account_exports.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('account_exports'));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('account_exports', [
            'id', 'account_id', 'reason', 'requested_at', 'ready_at', 'expires_at', 'manifest_key', 'created_at', 'updated_at',
        ]));
    }

    private function finished(ExportReason $reason): void
    {
        $this->exports->request($this->account, $reason)->forceFill(['ready_at' => now()])->save();
    }

    private function assertRefused(ExportReason $reason, ?string $nextAt): void
    {
        $before = AccountExport::query()->count();

        try {
            $this->exports->request($this->account, $reason);
            $this->fail('Eksportas neturėjo prasidėti.');
        } catch (ExportRefused $refused) {
            $this->assertSame($nextAt, $refused->nextAt?->format('Y-m-d H:i:s'));
        }

        $this->assertSame($before, AccountExport::query()->count());
    }
}
