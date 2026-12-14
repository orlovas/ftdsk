<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Galerijos svečias ir vienintelis jo sąrašas (D-282, F1). El. paštas nepatvirtintas.
 *
 * @property string $id
 * @property string $album_id
 * @property string $email
 * @property int|null $pick_limit N; null – paprasta atranka be „Pateikti“
 * @property string|null $instruction
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reopened_at
 * @property Carbon|null $created_at
 * @property-read Album $album
 */
class Guest extends Model
{
    use HasUlids;

    /** Ilgiausia fotografo instrukcija: stulpelis, forma ir patikra. */
    public const INSTRUCTION_LENGTH = 500;

    protected $fillable = ['album_id', 'email'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pick_limit' => 'integer',
            'submitted_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /**
     * Visos pažymėtos nuotraukos, ir ištrintos: kurias rodyti, sprendžia skaitantysis (F6).
     *
     * @return BelongsToMany<Photo, $this>
     */
    public function marked(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'guest_marks');
    }

    /**
     * @return HasMany<GuestDownload, $this>
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(GuestDownload::class);
    }
}
