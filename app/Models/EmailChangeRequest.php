<?php

namespace App\Models;

use App\Support\SecretToken;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Prašymas pakeisti paskyros el. paštą (D-208, D-306). Duomenų bazėje – tik žetono maiša. Kuria EmailChangeIssuer.
 *
 * @property string $id
 * @property string $account_id
 * @property string $new_email
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon $created_at
 * @property-read Account $account
 */
class EmailChangeRequest extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'account_id',
        'new_email',
        'token_hash',
        'expires_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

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
     * Ar nuoroda dar tinka: nepanaudota ir nepasibaigusi (naujas prašymas ankstesnio expires_at nustato į dabar).
     */
    public function usable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
