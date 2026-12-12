<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use UnexpectedValueException;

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
     * Turinio maiša iš rakto (Photo::previewKey): ja patikrinami iš saugyklos perskaityti baitai.
     */
    public function contentHash(): string
    {
        if (preg_match('/-([0-9a-f]{16})\.[a-z0-9]+$/D', $this->key, $match) !== 1) {
            throw new UnexpectedValueException('No content hash in preview key '.$this->key.'.');
        }

        return $match[1];
    }

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
