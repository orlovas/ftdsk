<?php

namespace App\Models;

use App\Enums\Plan;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string|null $slug
 * @property string|null $email
 * @property Plan $plan
 * @property int $bytes_originals
 */
class Account extends Model
{
    use HasUlids;

    protected $fillable = [
        'plan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'bytes_originals' => 'integer',
        ];
    }

    /**
     * Kaip el. paštas saugomas ir ieškomas: be tarpų kraštuose, mažosiomis raidėmis.
     */
    public static function normalizeEmail(mixed $input): string
    {
        return is_string($input) ? Str::lower(trim($input)) : '';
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
