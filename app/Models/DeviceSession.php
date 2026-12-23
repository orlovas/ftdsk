<?php

namespace App\Models;

use App\Models\Concerns\ExpiresWhenIdle;
use App\Support\SecretToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $account_id
 * @property string|null $invite_id
 * @property string $token_hash
 * @property string|null $user_agent
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property-read Account $account
 */
class DeviceSession extends Model
{
    use ExpiresWhenIdle;
    use HasUlids;

    protected $fillable = [
        'account_id',
        'invite_id',
        'token_hash',
        'user_agent',
        'last_seen_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Naujas paskyros įrenginys (iš pakvietimo arba iš laiško nuorodos). Grąžina žetoną slapukui.
     */
    public static function open(Account $account, ?Invite $invite, ?string $userAgent): string
    {
        $token = SecretToken::generate();

        self::query()->create([
            'account_id' => $account->id,
            'invite_id' => $invite?->id,
            'token_hash' => SecretToken::hash($token),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            'last_seen_at' => Carbon::now(),
        ]);

        return $token;
    }

    public static function findActiveByToken(string $token): ?self
    {
        return self::query()
            ->where('token_hash', SecretToken::hash($token))
            ->active()
            ->first();
    }

    /**
     * Galiojantys įrenginiai: neatšaukti ir neapleisti (ExpiresWhenIdle). Paskyros be el. pašto įrenginiai pagal laiką
     * neatsijungia: ji neturėtų kaip prisijungti iš naujo.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at')->where(function (Builder $query): void {
            $this->whereUsedRecently($query, 'last_seen_at');
            $query->orWhereHas('account', fn (Builder $account) => $account->whereNull('email'));
        });
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function revoke(): void
    {
        $this->revoked_at = Carbon::now();
        $this->save();
    }
}
