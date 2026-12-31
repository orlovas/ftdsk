<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use App\Media\MediaRegistry;
use App\Support\Sections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Būseną, deleted_at ir archived_at keičia tik App\Services\PhotoTransitions.
 *
 * @property string $id
 * @property string $album_id
 * @property PhotoStatus $status
 * @property string $kind Medijos tipas (config ftdsk.media.types), pagal įkėlimo plėtinį
 * @property string $original_key
 * @property string $original_name
 * @property string|null $section Skyrius, į kurį perkelta; null – pirmas original_name aplankas. Skaityti per sectionName()
 * @property int $bytes_declared
 * @property int|null $bytes
 * @property int|null $uploaded_seq
 * @property string|null $crc32
 * @property string|null $sha256
 * @property int|null $width
 * @property int|null $height
 * @property string|null $avg_color
 * @property Carbon $upload_expires_at
 * @property Carbon|null $archived_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $taken_at
 * @property Carbon|null $purged_at
 * @property int|null $position
 * @property-read Album $album
 */
class Photo extends Model
{
    use HasUlids;

    /** Tas pats „image“, kurį duoda stulpelio numatytoji reikšmė: eilutė, dar neperskaityta iš bazės, kind neturi būti null. */
    protected $attributes = ['kind' => 'image'];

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
            'width' => 'integer',
            'height' => 'integer',
            'upload_expires_at' => 'datetime',
            'archived_at' => 'datetime',
            'deleted_at' => 'datetime',
            'taken_at' => 'datetime',
            'purged_at' => 'datetime',
            'position' => 'integer',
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
     * Visų vienos nuotraukos peržiūrų aplankas, su „/“ gale. Trinant pagal jį, ne identifikatorius (tuščia eilutė,
     * „..“) reikštų daug platesnį aplanką, todėl priimami tik ULID.
     */
    public static function previewFolder(string $albumId, string $photoId): string
    {
        if (! Str::isUlid($albumId) || ! Str::isUlid($photoId)) {
            throw new InvalidArgumentException('Not a photo: '.$albumId.'/'.$photoId);
        }

        return 'p/'.$albumId.'/'.$photoId.'/';
    }

    /**
     * Varianto raktas: p/{album}/{photo}/{variant}-{hash}.{ext} (B-02, 0.2). Bunny peržiūras atiduoda viešai,
     * todėl kelio negalima atspėti: albumo ir nuotraukos ULID plius turinio maiša. Naujas variantas – naujas raktas.
     */
    public static function previewKey(string $albumId, string $photoId, string $variant, string $contentHash, string $extension): string
    {
        return self::previewFolder($albumId, $photoId).$variant.'-'.$contentHash.'.'.$extension;
    }

    /**
     * Esamo varianto raktas. Kviesti tik Album::visiblePhotos() atrinktoms nuotraukoms: jos turi abu variantus.
     */
    public function variantKey(string $variant): string
    {
        $preview = $this->previews->firstWhere('variant', $variant);

        if ($preview === null) {
            throw new LogicException('The photo has no preview variant: '.$variant);
        }

        return $preview->key;
    }

    /**
     * Miniatiūros vietos stilius: ir tinklelis, ir peržiūra rezervuoja vietą iš proporcijos ir užlieja ją vidutine
     * spalva (D-127). Tik nuotraukoms su pločiu ir aukščiu (visiblePhotos).
     */
    public function tileStyle(): string
    {
        return '--ratio: '.round((int) $this->width / (int) $this->height, 4)
            .($this->avg_color === null ? '' : '; background-color: '.$this->avg_color);
    }

    /** Skyrius, kuriame nuotrauka rodoma; tuščias – be skyriaus. */
    public function sectionName(): string
    {
        return $this->section ?? Sections::of($this->original_name);
    }

    /**
     * Perkėlimas original_name nekeičia: pagal jį įkėlimas atpažįsta tą patį failą, kai aplankas nutempiamas dar kartą.
     */
    public function moveToSection(string $section): void
    {
        $this->section = $section === Sections::of($this->original_name) ? null : $section;
    }

    /** Kelias su skyriaus, kuriame nuotrauka rodoma, aplanku: taip ji vadinasi archyve ir taip rikiuojama pagal vardą. */
    public function placedName(): string
    {
        if ($this->section === null) {
            return $this->original_name;
        }

        $folder = Sections::of($this->original_name);
        $rest = $folder === '' ? $this->original_name : substr($this->original_name, strlen($folder) + 1);

        // Be skyriaus poaplankis atrodytų kaip skyrius.
        return $this->section === '' ? basename($rest) : $this->section.'/'.$rest;
    }

    /**
     * Vardas, kuriuo svečias gauna originalą: kelias su skyriaus aplanku („Ceremonija/IMG_1.jpg“),
     * todėl skyrikliai pakeičiami: vienas vardas ir nuorodai be JS, ir meniu „Pasidalinti“.
     */
    public function downloadName(): string
    {
        return str_replace(['/', '\\'], '_', $this->placedName());
    }

    /**
     * Content-Type, su kuriuo atiduodamas originalas: pagal vardo plėtinį, nepaisant raidžių dydžio
     * (config ftdsk.media.types). Nežinomas plėtinys ar vardas be jo – atsarginis tipas.
     */
    public function downloadContentType(): string
    {
        $extension = strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));

        return MediaRegistry::current()->contentType($extension) ?? (string) config('ftdsk.download.default_content_type');
    }

    /**
     * Laukia antros kopijos: „Paruošta“, ne ištrinta, dar be archived_at. Vienintelė vieta, kur tai apibrėžta: iš jos
     * skaičiuojami ir albumo „Dvi kopijos“ (Album::withPhotoCounts), ir perspėjimai bei komandos (6c).
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeAwaitingSecondCopy(Builder $query): void
    {
        $query->where('status', PhotoStatus::Ready)->whereNull('deleted_at')->whereNull('archived_at');
    }

    /**
     * @return HasMany<Preview, $this>
     */
    public function previews(): HasMany
    {
        return $this->hasMany(Preview::class);
    }

    /**
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /**
     * Šiukšlinėje (F3, D-358): ištrinta ne seniau kaip trash.days ir dar neištrinta fiziškai. Tik tokią galima atkurti.
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeInTrash(Builder $query): void
    {
        $query->whereNull('purged_at')->where('deleted_at', '>', self::trashTermEnd());
    }

    /**
     * Metas ištrinti fiziškai (F3): terminas ir atsarga praėjo, o galerija neužblokuota operatoriaus (užblokuoto
     * turinio netrinam: tai gali būti įrodymas).
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeDueForPurge(Builder $query): void
    {
        $query->whereNull('purged_at')->where('deleted_at', '<=', self::purgeBefore())
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at'));
    }

    /**
     * Nepavykę ir netinkami failai, nesikeitę nuo $since; užblokuotos galerijos neliečiamos (kaip scopeDueForPurge).
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeUnusableSince(Builder $query, Carbon $since): void
    {
        $query->whereIn('status', [PhotoStatus::Failed, PhotoStatus::Rejected])->whereNull('deleted_at')->where('updated_at', '<=', $since)
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at'));
    }

    public static function purgeBefore(): Carbon
    {
        return self::trashTermEnd()->subMinutes((int) config('ftdsk.trash.purge_grace_minutes'));
    }

    /** Kas pateko į šiukšlinę šiuo metu ar anksčiau, to atkurti nebegalima: trash.days praėjo. */
    public static function trashTermEnd(): Carbon
    {
        return now()->subDays((int) config('ftdsk.trash.days'));
    }
}
