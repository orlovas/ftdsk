<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lightroom įskiepio tokenas (L6). Išduoda, tikrina ir atšaukia tik App\Services\ApiTokens.
 *
 * @property string $id
 * @property string $account_id
 * @property string $name
 * @property string $token_hash
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property-read Account $account
 */
class ApiToken extends Model
{
    use HasUlids;

    /** Ilgiausias pavadinimas: stulpelio dydis, formos ir jos patikra. */
    public const NAME_LENGTH = 60;

    public const UPDATED_AT = null;

    protected $fillable = ['account_id', 'name', 'token_hash'];

    /**
     * Maiša neturi patekti į JSON ar žurnalus.
     *
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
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
