<?php

namespace App\Models;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Viena albumo ZIP dalis (D-039, D-041).
 *
 * @property string $id
 * @property string $album_id
 * @property ZipVariant $variant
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
     * Numatytoji rūšis sutampa su stulpelio numatytąja reikšme: ką tik sukurta eilutė iškart turi `variant`.
     *
     * @var array<string, string>
     */
    protected $attributes = ['variant' => 'original'];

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
            'variant' => ZipVariant::class,
        ];
    }

    /** Pagal ką eilutė sutampa su planuojama dalimi: rūšis, numeris ir sudėties maiša. */
    public static function identityOf(ZipVariant $variant, int $number, string $manifestHash): string
    {
        return $variant->value.'-'.$number.'-'.$manifestHash;
    }

    public function identity(): string
    {
        return self::identityOf($this->variant, $this->number, $this->manifest_hash);
    }

    /**
     * Albumo dabartinės epochos eilutės: senesnių nebeliečia nei sulyginimas, nei svečias (D-129).
     *
     * @param  Builder<ZipPart>  $query
     */
    public function scopeOfCurrentEpoch(Builder $query, Album $album): void
    {
        $query->where('album_id', $album->id)->where('epoch', (int) $album->epoch);
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }
}
