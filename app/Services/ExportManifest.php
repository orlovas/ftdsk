<?php

namespace App\Services;

use App\Enums\ZipVariant;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Models\RawFile;
use App\Support\GalleryLinks;
use App\Support\PhotoOrder;
use App\Support\Sections;
use App\Zip\ZipPlanner;
use Illuminate\Support\Carbon;
use RuntimeException;
use stdClass;

/**
 * Eksporto duomenų failas (D-051, D-450): paskyros profilis, albumai, skyriai, tvarka, failų vardai, svečiai ir jų žymos.
 * Slaptažodžių maišų, PIN, žetonų ir saugyklos raktų jame nėra. Rašoma po vieną albumą, o svečiai – po
 * vieną svečią: žymų galerijoje gali būti šimtai tūkstančių, ir visos kartu į darbuotojo atmintį netilptų.
 */
final class ExportManifest
{
    /** Pakeitus laukų prasmę, didinamas. */
    private const FORMAT = 1;

    public function __construct(private readonly ZipPlanner $planner) {}

    /**
     * @param  resource  $file
     */
    public function write(Account $account, $file): void
    {
        $this->put($file, '{"format":'.self::FORMAT.',"generated_at":'.$this->json(self::time(Carbon::now()))
            .',"account":'.$this->json($this->account($account)).',"albums":[');
        $separator = '';

        foreach (Album::query()->where('account_id', $account->id)->whereNull('trashed_at')->orderBy('id')->lazyById(20) as $album) {
            // Albumo objektas uždaromas tik po svečių, todėl be paskutinio skliausto.
            $this->put($file, $separator."\n".substr($this->json($this->album($account, $album)), 0, -1).',"guests":[');
            $this->guests($album, $file);
            $this->put($file, ']}');
            $separator = ',';
        }

        $this->put($file, "\n]}\n");
    }

    /**
     * @return array<string, mixed>
     */
    private function account(Account $account): array
    {
        return [
            'email' => $account->email,
            'address' => $account->slug,
            'name' => $account->display_name,
            'website' => $account->website_url,
            'instagram' => $account->instagram,
            'booking' => $account->booking_url,
            'language' => $account->preferredLocale(),
            'plan' => $account->effectivePlan()->value,
            'plan_until' => $account->plan_until?->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function album(Account $account, Album $album): array
    {
        // Kurioje ZIP dalyje ir kokiu vardu guli failas: vardas archyve gali skirtis („IMG_1 (2).jpg“).
        $zipped = [];

        foreach ($this->planner->plan($album, ZipVariant::Original) as $part) {
            foreach ($part->files as $planned) {
                $zipped[$planned->photoId] = ['part' => $part->number, 'name' => $planned->name];
            }
        }

        $photos = PhotoOrder::sort($album->photos()->whereNull('deleted_at')->whereNotNull('uploaded_seq')->get(), $album->sort_mode)
            ->map(fn (Photo $photo): array => [
                'id' => $photo->id,
                'section' => Sections::of($photo->original_name),
                'name' => $photo->original_name,
                'bytes' => $photo->bytes,
                'sha256' => $photo->sha256,
                'width' => $photo->width,
                'height' => $photo->height,
                'taken_at' => self::time($photo->taken_at),
                // Null – failas saugomas, bet ZIP jo nėra: apdoroti nepavyko.
                'zip' => $zipped[$photo->id] ?? null,
            ]);

        return [
            'title' => $album->title,
            'url' => $account->slug === null || $album->published_at === null ? null : GalleryLinks::shared($account->slug, $album->slug),
            'date' => $album->shot_on?->format('Y-m-d'),
            'created_at' => self::time($album->created_at),
            'published_at' => self::time($album->published_at),
            'access' => $album->access_mode?->value,
            // Užblokuotos operatoriaus galerijos ZIP dalys neruošiamos (D-272).
            'blocked' => $album->blocked_at !== null,
            'order' => $album->sort_mode,
            'cover' => $album->cover_photo_id,
            'cover_phone' => $album->cover_phone_photo_id,
            'cover_phone_frame' => $album->cover_phone_frame,
            'cover_desktop_frame' => $album->cover_desktop_frame,
            'photos' => Sections::sort($photos, $album->section_order ?? [])->all(),
            // Patys RAW į eksportą neįeina, jie atsisiunčiami iš albumo (D-451).
            'raw_files' => $album->rawFiles()->downloadable()->orderBy('original_name')->get()
                ->map(fn (RawFile $raw): array => ['name' => $raw->original_name, 'bytes' => $raw->bytes, 'sha256' => $raw->sha256])->all(),
        ];
    }

    /**
     * @param  resource  $file
     */
    private function guests(Album $album, $file): void
    {
        $separator = '';

        foreach ($album->guests()->orderBy('id')->lazyById(100) as $guest) {
            // Be Photo modelių: svečias gali būti pažymėjęs visą galeriją.
            $marked = $guest->marked()->whereNull('photos.deleted_at')->orderBy('photos.original_name')->orderBy('photos.id')
                ->toBase()->get(['photos.id', 'photos.original_name as name'])
                ->map(fn (stdClass $photo): array => ['id' => $photo->id, 'name' => $photo->name])->all();

            $this->put($file, $separator.$this->json([
                'email' => $guest->email,
                'limit' => $guest->pick_limit,
                'instruction' => $guest->instruction,
                'submitted_at' => self::time($guest->submitted_at),
                'marked' => $marked,
            ]));
            $separator = ',';
        }
    }

    private static function time(?Carbon $at): ?string
    {
        return $at?->copy()->utc()->toIso8601ZuluString();
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  resource  $file
     */
    private function put($file, string $text): void
    {
        if (fwrite($file, $text) !== strlen($text)) {
            throw new RuntimeException('Writing the export data file failed.');
        }
    }
}
