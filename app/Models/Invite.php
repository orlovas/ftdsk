<?php

namespace App\Models;

use App\Enums\InviteStatus;
use App\Enums\Plan;
use App\Support\Limits;
use App\Support\SecretToken;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $token_hash
 * @property Plan $plan
 * @property string|null $account_id
 * @property int $max_devices
 * @property Carbon $expires_at
 * @property Carbon|null $plan_until Kada baigiasi ftdsk+; aktyvavus pereina į paskyrą (D-328)
 * @property-read Account|null $account
 */
class Invite extends Model
{
    use HasUlids;

    protected $fillable = [
        'token_hash',
        'plan',
        'max_devices',
        'expires_at',
        'plan_until',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'max_devices' => 'integer',
            'plan_until' => 'datetime',
            'expires_at' => 'datetime',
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

    /**
     * @return HasMany<DeviceSession, $this>
     */
    public function deviceSessions(): HasMany
    {
        return $this->hasMany(DeviceSession::class);
    }

    /**
     * Užimtų vietų skaičius: tik neatšaukti įrenginiai.
     * Atskiro skaitiklio nėra, kad skaičius negalėtų išsiskirti su tikrove.
     */
    public function devicesInUse(): int
    {
        return $this->deviceSessions()->whereNull('revoked_at')->count();
    }

    /**
     * ftdsk+ be el. pašto neįjungiamas (Q-125): be adreso nebūtų kur parašyti apie tarifo pabaigą ir RAW ištrynimą.
     * Todėl adreso, jei paskyra jo dar neturi, prašoma priimant pakvietimą.
     */
    public function needsEmail(): bool
    {
        return ($this->account?->effectivePlan() ?? $this->plan) === Plan::Plus && $this->account?->email === null;
    }

    /**
     * Galiojanti įrenginių riba: pakvietimo riba, bet ne daugiau nei paskyrai sutarta riba.
     */
    public function maxDevices(): int
    {
        return $this->account === null
            ? $this->max_devices
            : min($this->max_devices, Limits::for($this->account)->maxDevices());
    }

    public function status(): InviteStatus
    {
        if ($this->expires_at->isPast()) {
            return InviteStatus::Expired;
        }

        // Pakvietimas galioja iki el. pašto susiejimo (D-072). Susietu laikomas paštas, per kurį bent kartą prisijungta
        // (įrenginys be pakvietimo): su klaida įvestame adrese pakvietimas lieka vienintelis kelias atgal.
        if ($this->account !== null && $this->account->deviceSessions()->whereNull('invite_id')->exists()) {
            return InviteStatus::EmailLogin;
        }

        if ($this->devicesInUse() >= $this->maxDevices()) {
            return InviteStatus::Exhausted;
        }

        return InviteStatus::Active;
    }
}
