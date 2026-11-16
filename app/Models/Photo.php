<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Būseną ir deleted_at keičia tik App\Services\PhotoTransitions.
 *
 * @property string $id
 * @property string $album_id
 * @property PhotoStatus $status
 * @property string $original_key
 * @property string $original_name
 * @property int $bytes_declared
 * @property int|null $bytes
 * @property int|null $uploaded_seq
 * @property Carbon $upload_expires_at
 * @property Carbon|null $archived_at
 * @property Carbon|null $deleted_at
 * @property-read Album $album
 */
class Photo extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhotoStatus::class,
            'bytes_declared' => 'integer',
            'bytes' => 'integer',
            'uploaded_seq' => 'integer',
            'upload_expires_at' => 'datetime',
            'archived_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Originalo raktas saugykloje: o/{account}/{album}/{photo} (B-02, 0.2).
     * Failo vardo rakte nėra, o pats raktas niekada nekeičiamas (5 invariantas).
     */
    public static function originalKey(Album $album, string $photoId): string
    {
        return 'o/'.$album->account_id.'/'.$album->id.'/'.$photoId;
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
