<?php

namespace App\Models;

use App\Enums\ZipPartState;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Viena albumo ZIP dalis (D-039, D-041).
 *
 * @property string $id
 * @property string $album_id
 * @property int $number
 * @property string $manifest_hash
 * @property string $key
 * @property int $bytes
 * @property int $files
 * @property int $first_seq
 * @property int $last_seq
 * @property int $epoch
 * @property ZipPartState $state
 * @property-read Album $album
 */
class ZipPart extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'bytes' => 'integer',
            'files' => 'integer',
            'first_seq' => 'integer',
            'last_seq' => 'integer',
            'epoch' => 'integer',
            'state' => ZipPartState::class,
        ];
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
