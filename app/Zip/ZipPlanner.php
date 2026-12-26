<?php

namespace App\Zip;

use App\Enums\ZipVariant;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Preview;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Suskirsto albumo nuotraukas į ZIP dalis (D-041): įkėlimo tvarka, dalyje ne daugiau ftdsk.zip.max_part_bytes
 * baitų ir max_files failų. Nieko neįrašo.
 *
 * Web dydžio dalys (WS2) skaičiuojamos atskirai iš web variantų. Kol bent viena matoma nuotrauka jo neturi (apdorota
 * prieš D-283 ir dar nepapildyta), web dalių nėra: archyvas jos netekėtų. Nematoma nuotrauka web dalyje vietos
 * nelaiko (jos dydis nežinomas), bet vardą gauna. Vardai tokie kaip originalų archyve, išskyrus plėtinį ir vieną atvejį:
 * kai po pakeitimo į .jpg du vardai sutampa („a.heic“ ir „a.jpg“), vėliau įkeltas gauna „ (2)“, nors originalų archyve
 * abu vardai lieka.
 *
 * Ribos ir vardai skaičiuojami iš priimtų nuotraukų, o ne tik iš matomų. Nematomai (dar apdorojamai,
 * nepavykusiai, po paskelbimo pakeistai) vieta dalyje paliekama, todėl jai dingus ar atsiradus keičiasi tik jos
 * dalis, o naujos keliauja į paskutinę dalį arba į naują. Kaina: tokia dalis mažesnė už ribą arba jos visai nėra.
 * Pakeistoms iki paskelbimo vietos nelieka: tada dalių dar nebuvo.
 *
 * Tai laikosi, kol nuotraukų eilutės netrinamos (2 invariantas), o uploaded_seq, original_name ir bytes po
 * priėmimo nesikeičia (išimtys: atkurta iš šiukšlinės gali gauti numerį, o skyrių pervadinus ar nuotrauką perkėlus į kitą keičiasi vardai – tada
 * tos dalys statomos iš naujo, nes vardas įeina į sudėties maišą). Pakeitus ribas ar ArchiveNames taisykles dalys bus statomos iš naujo.
 */
final class ZipPlanner
{
    /**
     * @return list<PlannedPart> numeriai gali turėti tarpų: dalies be nė vienos matomos nuotraukos sąraše nėra
     */
    public function plan(Album $album, ZipVariant $variant = ZipVariant::Original): array
    {
        // Pirma matomos: tarp dviejų užklausų priimta nuotrauka tiesiog liks kitam kartui.
        $visibleIds = $album->visiblePhotos()->pluck('id')->all();
        $web = null;

        if ($variant === ZipVariant::Web) {
            $web = Preview::query()
                ->where('variant', ZipVariant::Web->value)
                ->whereIn('photo_id', $album->photos()->select('id'))
                ->get()
                ->keyBy('photo_id');

            if (array_diff($visibleIds, $web->keys()->all()) !== []) {
                return [];
            }
        }

        $publishedAt = $album->published_at ?? Carbon::now();
        $accepted = $album->photos()
            ->whereNotNull('uploaded_seq')
            ->where(fn ($photos) => $photos->whereNull('deleted_at')->orWhere('deleted_at', '>=', $publishedAt))
            ->orderBy('uploaded_seq')
            ->orderBy('id')
            ->cursor();

        return $this->split($accepted, $visibleIds, $web);
    }

    /**
     * @param  iterable<Photo>  $accepted  nuotraukos, kurioms skiriama vieta, uploaded_seq tvarka
     * @param  array<int, mixed>  $visibleIds  Album::visiblePhotos() raktai
     * @param  Collection<int|string, Preview>|null  $web  web variantai pagal photo_id; null – originalų dalys
     * @return list<PlannedPart>
     */
    public function split(iterable $accepted, array $visibleIds, ?Collection $web = null): array
    {
        $maxBytes = (int) config('ftdsk.zip.max_part_bytes');
        $maxFiles = (int) config('ftdsk.zip.max_files');
        $visible = array_flip($visibleIds);
        $names = new ArchiveNames;
        $variant = $web === null ? ZipVariant::Original : ZipVariant::Web;
        $extension = $web === null ? null : (string) config('ftdsk.processing.variants.web.format');
        $parts = [];
        $files = [];
        $number = 1;
        $bytes = PlannedPart::END_BYTES;
        $slots = 0;

        // Savo aplanke likusios vardą gauna pirmos: perkėlus kitą tuo pačiu vardu, numeris tenka jai.
        foreach ($accepted as $photo) {
            if ($photo->section === null) {
                $names->nameFor($photo->placedName(), $extension, $photo->original_name);
            }
        }

        foreach ($accepted as $photo) {
            $name = $names->nameFor($photo->placedName(), $extension, $photo->original_name);

            if ($web !== null && ! isset($visible[$photo->id])) {
                continue;
            }

            $preview = $web?->get($photo->id);
            $file = new PlannedFile(
                $photo->id,
                $name,
                $preview === null ? $photo->original_key : $preview->key,
                (int) ($preview === null ? $photo->bytes : $preview->bytes),
                $preview === null ? (string) $photo->sha256 : $preview->contentHash(),
                $preview === null ? (string) $photo->crc32 : null,
                (int) $photo->uploaded_seq,
                (int) $photo->created_at?->getTimestamp(),
            );

            if ($slots > 0 && ($slots === $maxFiles || $bytes + $file->archivedBytes() > $maxBytes)) {
                if ($files !== []) {
                    $parts[] = new PlannedPart($number, $files, $variant);
                }

                [$number, $files, $bytes, $slots] = [$number + 1, [], PlannedPart::END_BYTES, 0];
            }

            if ($bytes + $file->archivedBytes() > $maxBytes) {
                // Su tikromis ribomis neįmanoma (failas ne didesnis už tarifo ribą; paskyros ribą, viršijančią ZIP dalį, turi atmesti administravimo forma, LIM3): geriau klaida nei per didelė dalis.
                throw new RuntimeException('Photo '.$file->photoId.' does not fit into a ZIP part.');
            }

            $bytes += $file->archivedBytes();
            $slots++;

            if (isset($visible[$file->photoId])) {
                $files[] = $file;
            }
        }

        if ($files !== []) {
            $parts[] = new PlannedPart($number, $files, $variant);
        }

        return $parts;
    }
}
