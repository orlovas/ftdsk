<?php

namespace App\Models;

use App\Enums\Plan;
use App\Storage\OriginalStore;
use Illuminate\Database\Eloquent\Builder;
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
     * Ką galima atsisiųsti: įkelta ir neištrinta.
     *
     * @param  Builder<RawFile>  $query
     */
    public function scopeDownloadable(Builder $query): void
    {
        $query->whereNull('deleted_at')->whereNotNull('uploaded_at');
    }

    /**
     * Ką mato svečias: tik patikrinti failai (parašas ir SHA-256). Vienas apibrėžimas sąrašui ir nuorodai.
     *
     * @param  Builder<RawFile>  $query
     */
    public function scopeForGuests(Builder $query): void
    {
        $this->scopeDownloadable($query);
        $query->whereNotNull('sha256');
    }

    /** Pasirašyta saugyklos nuoroda; vardas – be poaplankių, juos kuria pati naršyklė. */
    public function downloadUrl(OriginalStore $originals): string
    {
        return $originals->downloadUrl(
            $this->original_key,
            basename($this->original_name),
            'application/octet-stream',
            now()->addMinutes((int) config('ftdsk.download.url_ttl_minutes')),
        );
    }

    /**
     * Eilutė atsisiuntimo sąraše (public/js/raw-download.js). sha256 – kad diske jau esantis failas tuo pačiu vardu ir
     * dydžiu nebūtų palaikytas šiuo; null, kol nepatikrinta.
     *
     * @return array{id: string, name: string, bytes: int, sha256: string|null}
     */
    public function listing(): array
    {
        return ['id' => $this->id, 'name' => $this->original_name, 'bytes' => (int) $this->bytes, 'sha256' => $this->sha256];
    }

    /**
     * Šiukšlinėje, kaip nuotrauka (Photo::scopeInTrash): atkurti galima tik priimtą failą.
     *
     * @param  Builder<RawFile>  $query
     */
    public function scopeInTrash(Builder $query): void
    {
        $query->whereNull('purged_at')->whereNotNull('uploaded_at')->where('deleted_at', '>', Photo::trashTermEnd());
    }

    /**
     * Metas ištrinti fiziškai, kaip Photo::scopeDueForPurge; atmesti ir nebaigti įkėlimai – taip pat.
     *
     * @param  Builder<RawFile>  $query
     */
    public function scopeDueForPurge(Builder $query): void
    {
        $query->whereNull('purged_at')->where('deleted_at', '<=', Photo::purgeBefore())
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at'));
    }

    /**
     * Pasibaigus ftdsk+ terminui (accounts.raw_erase_after, D-354) trinami visi paskyros RAW, ir gyvi. Sprendžia ir
     * tarifas: grįžusios į ftdsk+ paskyros data nieko nebereiškia. Užblokuotos galerijos neliečiamos.
     *
     * @param  Builder<RawFile>  $query
     */
    public function scopeDueForErasure(Builder $query): void
    {
        $query->whereNull('purged_at')->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at')
            ->whereHas('account', fn (Builder $account) => $account->where('plan', Plan::Free)
                ->where('raw_erase_after', '<=', Carbon::now())));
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
