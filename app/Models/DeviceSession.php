<?php

namespace App\Models;

use App\Support\SecretToken;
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
            ->whereNull('revoked_at')
            ->first();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Kada įrenginys matytas paskutinį kartą, fotografo laiku (ftdsk.display_timezone).
     */
    public function lastSeenForDisplay(): ?string
    {
        return $this->last_seen_at?->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d H:i');
    }

    public function revoke(): void
    {
        $this->revoked_at = Carbon::now();
        $this->save();
    }
}
