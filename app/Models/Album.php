<?php

namespace App\Models;

use App\Enums\AccessMode;
use App\Enums\AlbumState;
use App\Enums\GuestEmailAsk;
use App\Enums\PhotoStatus;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property string $id
 * @property string $account_id
 * @property string $slug
 * @property string $title
 * @property Carbon|null $shot_on
 * @property string|null $cover_photo_id
 * @property string|null $cover_phone_photo_id
 * @property array<string, mixed>|null $cover_phone_frame
 * @property array<string, mixed>|null $cover_desktop_frame
 * @property AccessMode|null $access_mode
 * @property string|null $password_hash
 * @property string|null $temp_password_hash
 * @property Carbon|null $temp_password_expires_at
 * @property Carbon|null $published_at
 * @property Carbon|null $trashed_at
 * @property Carbon|null $purged_at
 * @property string $sort_mode
 * @property list<string>|null $section_order
 * @property Carbon|null $blocked_at
 * @property string|null $blocked_reason
 * @property string|null $blocked_report_id
 * @property bool $raw_for_guests
 * @property GuestEmailAsk $guest_email_ask
 * @property string|null $download_pin_encrypted
 * @property bool $pin_singles_free
 * @property bool $pin_web_free
 * @property Carbon|null $created_at
 * @property int|null $photos_uploading
 * @property int|null $photos_processing
 * @property int|null $photos_ready
 * @property int|null $photos_problem
 * @property int|null $photos_unarchived
 * @property-read Account $account
 */
class Album extends Model
{
    use HasUlids;

    /** Ilgiausias galerijos pavadinimas: formos, jų patikra ir klaidos tekstas. */
    public const TITLE_LENGTH = 200;

    /** Kaip stulpelių numatytosios: dar neperskaityta iš bazės eilutė neturi turėti null. */
    protected $attributes = [
        'sort_mode' => 'time', 'raw_for_guests' => false, 'guest_email_ask' => 'action',
        'download_pin_encrypted' => null, 'pin_singles_free' => false, 'pin_web_free' => false,
    ];

    protected $fillable = [
        'account_id',
        'slug',
        'title',
        'access_mode',
    ];

    /**
     * Slaptažodžių maišos ir PIN niekur neturi patekti į JSON ar žurnalus.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
        'temp_password_hash',
        'download_pin_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shot_on' => 'date',
            'access_mode' => AccessMode::class,
            'published_at' => 'datetime',
            'temp_password_expires_at' => 'datetime',
            'trashed_at' => 'datetime',
            'purged_at' => 'datetime',
            'section_order' => 'array',
            'cover_phone_frame' => 'array',
            'cover_desktop_frame' => 'array',
            'blocked_at' => 'datetime',
            'raw_for_guests' => 'boolean',
            'guest_email_ask' => GuestEmailAsk::class,
            // Skaitoma – jau iššifruotas PIN, bazėje – tik šifras.
            'download_pin_encrypted' => 'encrypted',
            'pin_singles_free' => 'boolean',
            'pin_web_free' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Visos albumo nuotraukų eilutės, įskaitant pakeistas ir nepavykusias.
     *
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * Svečiai su jų atranka (D-282).
     *
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /**
     * Albumo RAW failai, įskaitant ištrintus (D-352). Nuotraukų užklausos jų nemato.
     *
     * @return HasMany<RawFile, $this>
     */
    public function rawFiles(): HasMany
    {
        return $this->hasMany(RawFile::class);
    }

    /**
     * Galerijų, kuriose yra atsisiunčiamų RAW, pavadinimai: laiškams apie ftdsk+ pabaigą ir RAW terminą (D-373).
     * Užblokuotos neįtraukiamos: jų RAW netrinami (atblokavus terminas atidedamas, AlbumBlocker).
     *
     * @return list<string>
     */
    public static function titlesWithRaw(string $accountId): array
    {
        return array_values(self::query()->withRaw()->where('account_id', $accountId)->orderBy('title')->pluck('title')->all());
    }

    /**
     * @param  Builder<Album>  $query
     */
    public function scopeWithRaw(Builder $query): void
    {
        $query->whereNull('blocked_at')->whereHas('rawFiles', fn (Builder $files) => $files->whereNull('deleted_at')->whereNotNull('uploaded_at'));
    }

    /**
     * Nuotraukos, kurias svečias mato, albumo tvarka. Vienintelis šio sąrašo apibrėžimas: iš jo imami tinklelis,
     * peržiūra, atsisiuntimas ir viršelio pasirinkimas, todėl to, ko puslapyje nėra, negalima nei atidaryti, nei
     * atsisiųsti, nei padaryti viršeliu. Be pločio, aukščio (D-127) ar be abiejų variantų nuotrauka nerodoma:
     * naršyklė negalėtų užrezervuoti vietos.
     *
     * @return HasMany<Photo, $this>
     */
    public function visiblePhotos(): HasMany
    {
        return $this->photos()
            ->whereNull('deleted_at')
            ->where('status', PhotoStatus::Ready)
            ->where('width', '>', 0)
            ->where('height', '>', 0)
            ->whereHas('previews', fn ($previews) => $previews->where('variant', 'thumb'))
            ->whereHas('previews', fn ($previews) => $previews->where('variant', 'view'))
            ->orderBy('uploaded_seq')
            ->orderBy('id');
    }

    /**
     * Viršelis iš matomų nuotraukų: fotografo pasirinkta, o jei jos tarp matomų nėra (nepasirinkta, dar
     * apdorojama po pakeitimo, nebematoma) – pirmoji. Pasirinkimas dėl to neištrinamas.
     *
     * @template T
     *
     * @param  Collection<int, T>  $visible  visiblePhotos() arba iš jų padaryti įrašai su „id“, ta pačia tvarka
     * @return T|null
     */
    public function coverAmong(Collection $visible): mixed
    {
        return $visible->firstWhere('id', $this->cover_photo_id) ?? $visible->first();
    }

    /**
     * Viršeliai albumų sąrašui: albumo id => nuotrauka arba null, kai rodyti nėra ko. Iš kiekvieno albumo
     * paimama tik pirma matoma ir pasirinktoji, o kurią rodyti, sprendžia coverAmong(). Užklausų skaičius nuo
     * albumų skaičiaus nepriklauso.
     *
     * @param  EloquentCollection<int, self>  $albums
     * @return Collection<string, Photo|null>
     */
    public static function coversOf(EloquentCollection $albums): Collection
    {
        $chosenIds = $albums->pluck('cover_photo_id')->filter()->values()->all();
        // limit() ryšyje, įkeliant kelis albumus iš karto, galioja kiekvienam albumui atskirai.
        $first = self::onePhotoPerAlbum($albums, fn (HasMany $photos) => $photos->limit(1));
        $chosen = self::onePhotoPerAlbum($albums, fn (HasMany $photos) => $photos->whereIn('photos.id', $chosenIds));

        return $albums->toBase()->mapWithKeys(fn (self $album) => [
            $album->id => $album->coverAmong(
                collect([$first->get($album->id), $chosen->get($album->id)])->filter()->values(),
            ),
        ]);
    }

    /**
     * Po vieną matomą nuotrauką iš albumo (albumo id => nuotrauka) su peržiūromis.
     *
     * @param  EloquentCollection<int, self>  $albums
     * @param  Closure(HasMany<Photo, self>): mixed  $narrow  susiaurina visiblePhotos() iki vienos
     * @return Collection<array-key, Photo>
     */
    private static function onePhotoPerAlbum(EloquentCollection $albums, Closure $narrow): Collection
    {
        return self::query()
            ->whereKey($albums->modelKeys())
            ->with(['visiblePhotos' => function (HasMany $photos) use ($narrow): void {
                $narrow($photos);
                $photos->with('previews');
            }])
            ->get()
            ->toBase()
            ->flatMap(fn (self $album) => $album->visiblePhotos)
            ->keyBy('album_id');
    }

    /**
     * Paskelbtas, ne šiukšlinėje ir neužblokuotas operatoriaus (D-272): tik tokiam albumui sudaromos ZIP dalys.
     *
     * @param  Builder<Album>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->whereNull('trashed_at')->whereNull('blocked_at');
    }

    /**
     * Įkėlimas ir apdorojimas baigėsi: nėra keliamų ir apdorojamų nuotraukų ir ftdsk.publication.quiet_minutes
     * niekas nesikeitė. Serveris nežino, kada naršyklė baigė siųsti, todėl vien būsenų neužtenka. Nuo to priklauso
     * ir skelbimas (AlbumPublisher), ir ZIP dalių sudarymas (ZipReconciler).
     *
     * @param  Builder<Album>  $query
     */
    public function scopeSettled(Builder $query): void
    {
        $quietSince = Carbon::now()->subMinutes((int) config('ftdsk.publication.quiet_minutes'));

        $query
            ->whereDoesntHave('photos', fn ($photos) => $photos->whereNull('deleted_at')
                ->whereIn('status', [PhotoStatus::Uploading, PhotoStatus::Processing]))
            // Čia ir pažymėtos deleted_at nuotraukos: jas pakeitus (D-128) updated_at taip pat keičiasi.
            ->whereDoesntHave('photos', fn ($photos) => $photos->where('updated_at', '>', $quietSince));
    }

    /**
     * Kabineto albumų sąrašas: paskyros albumai be šiukšlinės, naujausi viršuje, su skaičiais state() žodžiui.
     *
     * @return EloquentCollection<int, self>
     */
    public static function listOf(string $accountId): EloquentCollection
    {
        return self::withPhotoCounts()
            ->where('account_id', $accountId)
            ->whereNull('trashed_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Albumai su nuotraukų skaičiais pagal būseną (be pažymėtų deleted_at): jų reikia state(). photos_unarchived –
     * paruoštos nuotraukos be archived_at, t. y. dar be antros kopijos.
     *
     * @return Builder<Album>
     */
    public static function withPhotoCounts(): Builder
    {
        return self::query()->withCount([
            'photos as photos_uploading' => self::photosIn(PhotoStatus::Uploading),
            'photos as photos_processing' => self::photosIn(PhotoStatus::Processing),
            'photos as photos_ready' => self::photosIn(PhotoStatus::Ready),
            'photos as photos_problem' => self::photosIn(PhotoStatus::Failed, PhotoStatus::Rejected),
            'photos as photos_unarchived' => function ($photos): void {
                $photos->awaitingSecondCopy();
            },
        ]);
    }

    /**
     * @return Closure(Builder<Photo>): void
     */
    private static function photosIn(PhotoStatus ...$statuses): Closure
    {
        return function (Builder $photos) use ($statuses): void {
            $photos->whereNull('deleted_at')->whereIn('status', $statuses);
        };
    }

    /**
     * Būsena fotografui. Null – albume dar nėra nė vienos priimtos ar keliamos nuotraukos.
     * Veikia tik su withPhotoCounts() užkrautais skaičiais.
     */
    public function state(): ?AlbumState
    {
        return match (true) {
            $this->photos_uploading > 0 => AlbumState::Uploading,
            $this->photos_processing > 0 => AlbumState::Processing,
            $this->holdsTwoCopies() => AlbumState::TwoCopies,
            $this->photos_ready > 0 => AlbumState::Ready,
            default => null,
        };
    }

    /**
     * Ar albumas „Dvi kopijos“: visoms „skaičiuojamoms“ nuotraukoms įrašytas archived_at (D-171, B-02 PR 6).
     * Vienintelis „visų“ apibrėžimas.
     *
     * PROPOSED, Q-075 neuždaryta: skaičiuojamos visos nuotraukos, išskyrus failed, rejected ir pažymėtas deleted_at,
     * ir nė viena nėra uploading ar processing. Albumas be nė vienos paruoštos nuotraukos „Dviejų kopijų“ neturi.
     * Veikia tik su withPhotoCounts() užkrautais skaičiais.
     */
    public function holdsTwoCopies(): bool
    {
        return (int) $this->photos_uploading === 0
            && (int) $this->photos_processing === 0
            && (int) $this->photos_ready > 0
            && (int) $this->photos_unarchived === 0;
    }

    /**
     * Kiek nuotraukų albume jau priimta (originalas saugykloje patikrintas).
     */
    public function storedCount(): int
    {
        return (int) $this->photos_processing + (int) $this->photos_ready;
    }

    /**
     * Galerija šiukšlinėje (F3, D-358): ne seniau kaip trash.days ir dar neištrinta fiziškai.
     *
     * @param  Builder<Album>  $query
     */
    public function scopeInTrash(Builder $query): void
    {
        $query->whereNull('purged_at')->where('trashed_at', '>', Photo::trashTermEnd());
    }
}
