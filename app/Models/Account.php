<?php

namespace App\Models;

use App\Enums\Plan;
use App\Support\Locales;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string|null $slug
 * @property string|null $email
 * @property Plan $plan
 * @property int $bytes_originals
 * @property Carbon|null $email_verified_at
 * @property string|null $locale Kabineto ir laiškų kalba; null – numatytoji (Locales)
 * @property string|null $display_name
 * @property string|null $website_url
 * @property string|null $instagram
 * @property string|null $booking_url
 */
class Account extends Model implements HasLocalePreference
{
    use HasUlids;

    protected $fillable = [
        'plan',
        'display_name',
        'website_url',
        'instagram',
        'booking_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'bytes_originals' => 'integer',
            'email_verified_at' => 'datetime',
        ];
    }

    /**
     * Kalba, kuria siunčiami laiškai paskyros adresu (Mail::to($account)): nepasirinkta – numatytoji.
     */
    public function preferredLocale(): ?string
    {
        return Locales::ofAccount($this);
    }

    /**
     * Kaip el. paštas saugomas ir ieškomas: be tarpų kraštuose, mažosiomis raidėmis.
     */
    public static function normalizeEmail(mixed $input): string
    {
        return is_string($input) ? Str::lower(trim($input)) : '';
    }

    /**
     * Registracija laukia el. pašto patvirtinimo (G2): adresas nepatvirtintas, paskyra be kvietimo ir dar nė karto neturėjo
     * įrenginio (atšauktų taip pat). Tik tokiai paskyrai nuoroda iš laiško yra patvirtinimas, o ne vien prisijungimas.
     */
    public function awaitsVerification(): bool
    {
        return $this->email_verified_at === null
            && $this->invite()->doesntExist()
            && $this->deviceSessions()->doesntExist();
    }

    /**
     * @return HasOne<Invite, $this>
     */
    public function invite(): HasOne
    {
        return $this->hasOne(Invite::class);
    }

    /**
     * @return HasMany<Album, $this>
     */
    public function albums(): HasMany
    {
        return $this->hasMany(Album::class);
    }

    /**
     * @return HasMany<DeviceSession, $this>
     */
    public function deviceSessions(): HasMany
    {
        return $this->hasMany(DeviceSession::class);
    }
}
