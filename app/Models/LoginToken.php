<?php

namespace App\Models;

use App\Support\SecretToken;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vienkartinė prisijungimo nuoroda iš laiško (D-073). Duomenų bazėje – tik žetono maiša.
 *
 * @property string $id
 * @property string $account_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property-read Account $account
 */
class LoginToken extends Model
{
    use HasUlids;

    protected $fillable = [
        'account_id',
        'token_hash',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', SecretToken::hash($token))->first();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
