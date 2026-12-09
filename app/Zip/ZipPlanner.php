<?php

namespace App\Zip;

use App\Models\Album;
use App\Models\Photo;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Suskirsto albumo nuotraukas į ZIP dalis (D-041): įkėlimo tvarka, dalyje ne daugiau ftdsk.zip.max_part_bytes
 * baitų ir max_files failų. Nieko neįrašo.
 *
 * Ribos ir vardai skaičiuojami iš priimtų nuotraukų, o ne tik iš matomų. Nematomai (dar apdorojamai,
 * nepavykusiai, po paskelbimo pakeistai) vieta dalyje paliekama, todėl jai dingus ar atsiradus keičiasi tik jos
 * dalis, o naujos keliauja į paskutinę dalį arba į naują. Kaina: tokia dalis mažesnė už ribą arba jos visai nėra.
 * Pakeistoms iki paskelbimo vietos nelieka: tada dalių dar nebuvo.
 *
 * Tai laikosi, kol nuotraukų eilutės netrinamos (2 invariantas), o uploaded_seq, original_name ir bytes po
 * priėmimo nesikeičia. Pakeitus ribas ar ArchiveNames taisykles dalys bus statomos iš naujo.
 */
final class ZipPlanner
{
    /**
     * @return list<PlannedPart> numeriai gali turėti tarpų: dalies be nė vienos matomos nuotraukos sąraše nėra
     */
    public function plan(Album $album): array
    {
        // Pirma matomos: tarp dviejų užklausų priimta nuotrauka tiesiog liks kitam kartui.
        $visibleIds = $album->visiblePhotos()->pluck('id')->all();
        $publishedAt = $album->published_at ?? Carbon::now();
        $accepted = $album->photos()
            ->whereNotNull('uploaded_seq')
            ->where(fn ($photos) => $photos->whereNull('deleted_at')->orWhere('deleted_at', '>=', $publishedAt))
            ->orderBy('uploaded_seq')
            ->orderBy('id')
            ->cursor();

        return $this->split($accepted, $visibleIds);
    }

    /**
     * @param  iterable<Photo>  $accepted  nuotraukos, kurioms skiriama vieta, uploaded_seq tvarka
     * @param  array<int, mixed>  $visibleIds  Album::visiblePhotos() raktai
     * @return list<PlannedPart>
     */
    public function split(iterable $accepted, array $visibleIds): array
    {
        $maxBytes = (int) config('ftdsk.zip.max_part_bytes');
        $maxFiles = (int) config('ftdsk.zip.max_files');
        $visible = array_flip($visibleIds);
        $names = new ArchiveNames;
        $parts = [];
        $files = [];
        $number = 1;
        $bytes = PlannedPart::END_BYTES;
        $slots = 0;

        foreach ($accepted as $photo) {
            $file = new PlannedFile(
                $photo->id,
                $names->nameFor($photo->original_name),
                $photo->original_key,
                (int) $photo->bytes,
                (string) $photo->sha256,
                (string) $photo->crc32,
                (int) $photo->uploaded_seq,
                (int) $photo->created_at?->getTimestamp(),
            );

            if ($slots > 0 && ($slots === $maxFiles || $bytes + $file->archivedBytes() > $maxBytes)) {
                if ($files !== []) {
                    $parts[] = new PlannedPart($number, $files);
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
            $parts[] = new PlannedPart($number, $files);
        }

        return $parts;
    }
}
