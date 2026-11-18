<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vienas nuotraukos variantas saugykloje (Thumb, View ...). Eilutę sukuria tik PhotoTransitions kartu su „ready“.
 *
 * @property string $id
 * @property string $photo_id
 * @property string $variant
 * @property string $key
 * @property int $bytes
 */
class Preview extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
