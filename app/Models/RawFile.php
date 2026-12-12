<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RAW failas (arba jo .xmp) albume (D-352, D-353): viena kopija originalų saugykloje, be peržiūrų.
 *
 * @property string $id
 * @property string $album_id
 * @property string $original_key
 * @property string $original_name
 * @property int $bytes_declared
 * @property int|null $bytes
 * @property string|null $sha256
 * @property Carbon $upload_expires_at
 * @property Carbon|null $uploaded_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $purged_at
 * @property-read Album $album
 */
class RawFile extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bytes_declared' => 'integer',
            'bytes' => 'integer',
            'upload_expires_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'deleted_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    /**
     * Objekto raktas: r/{account}/{album}/{raw}. Vardo rakte nėra, raktas nekeičiamas (5 invariantas).
     */
    public static function originalKey(Album $album, string $rawId): string
    {
        return 'r/'.$album->account_id.'/'.$album->id.'/'.$rawId;
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
