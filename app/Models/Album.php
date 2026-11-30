<?php

namespace App\Models;

use App\Enums\AccessMode;
use App\Enums\AlbumState;
use App\Enums\PhotoStatus;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $account_id
 * @property string $slug
 * @property string $title
 * @property AccessMode|null $access_mode
 * @property string|null $password_hash
 * @property string|null $temp_password_hash
 * @property Carbon|null $temp_password_expires_at
 * @property Carbon|null $published_at
 * @property Carbon|null $trashed_at
 * @property Carbon|null $created_at
 * @property int|null $photos_uploading
 * @property int|null $photos_processing
 * @property int|null $photos_ready
 * @property int|null $photos_problem
 * @property-read Account $account
 */
class Album extends Model
{
    use HasUlids;

    protected $fillable = [
        'account_id',
        'slug',
        'title',
        'access_mode',
    ];

    /**
     * Slaptažodžių maišos niekur neturi patekti į JSON ar žurnalus.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
        'temp_password_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shot_on' => 'date',
            'access_mode' => AccessMode::class,
            'published_at' => 'datetime',
            'temp_password_expires_at' => 'datetime',
            'trashed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Visos albumo nuotraukų eilutės, įskaitant pakeistas ir nepavykusias.
     *
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * Albumai su nuotraukų skaičiais pagal būseną (be pažymėtų deleted_at): jų reikia state().
     *
     * @return Builder<Album>
     */
    public static function withPhotoCounts(): Builder
    {
        return self::query()->withCount([
            'photos as photos_uploading' => self::photosIn(PhotoStatus::Uploading),
            'photos as photos_processing' => self::photosIn(PhotoStatus::Processing),
            'photos as photos_ready' => self::photosIn(PhotoStatus::Ready),
            'photos as photos_problem' => self::photosIn(PhotoStatus::Failed, PhotoStatus::Rejected),
        ]);
    }

    /**
     * @return Closure(Builder<Photo>): void
     */
    private static function photosIn(PhotoStatus ...$statuses): Closure
    {
        return function (Builder $photos) use ($statuses): void {
            $photos->whereNull('deleted_at')->whereIn('status', $statuses);
        };
    }

    /**
     * Būsena fotografui. Null – albume dar nėra nė vienos priimtos ar keliamos nuotraukos.
     * Veikia tik su withPhotoCounts() užkrautais skaičiais.
     */
    public function state(): ?AlbumState
    {
        return match (true) {
            $this->photos_uploading > 0 => AlbumState::Uploading,
            $this->photos_processing > 0 => AlbumState::Processing,
            $this->photos_ready > 0 => AlbumState::Ready,
            default => null,
        };
    }

    /**
     * Kiek nuotraukų albume jau priimta (originalas saugykloje patikrintas).
     */
    public function storedCount(): int
    {
        return (int) $this->photos_processing + (int) $this->photos_ready;
    }
}
