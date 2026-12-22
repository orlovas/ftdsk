<?php

namespace App\Models;

use App\Enums\ExportReason;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vienas visų albumų eksporto prašymas (D-450…D-452). Sukuria tik App\Services\AccountExports.
 *
 * @property string $id
 * @property string $account_id
 * @property ExportReason $reason
 * @property Carbon $requested_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $expires_at
 * @property string|null $manifest_key null – dar neįrašytas arba jau ištrintas (D-502)
 * @property-read Account $account
 */
class AccountExport extends Model
{
    use HasUlids;

    protected $fillable = ['account_id', 'reason', 'requested_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => ExportReason::class,
            'requested_at' => 'datetime',
            'ready_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
