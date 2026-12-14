<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vienas svečio atsisiuntimas (D-282): ką fotografas mato prie svečio. Eilutė nekeičiama.
 *
 * @property string $id
 * @property string $guest_id
 * @property string $kind „photo“, „web“, „zip“ arba „raw“
 * @property string|null $photo_id
 * @property string|null $raw_file_id
 * @property Carbon|null $created_at
 */
class GuestDownload extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['guest_id', 'kind', 'photo_id', 'raw_file_id'];

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
