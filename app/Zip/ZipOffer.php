<?php

namespace App\Zip;

use App\Enums\ZipPartState;
use App\Models\Album;
use App\Models\ZipPart;

/**
 * Ką svečias dabar gali atsisiųsti ZIP archyvais: iš šio sąrašo imamas ir puslapis, ir atsisiuntimas. Dalys
 * skaičiuojamos iš to, kas albume matoma dabar, todėl pakeista sudėtis nebeduodama net ZipReconciler dar nepažymėjus
 * senos dalies „stale“. Eilutė tinka tik tos pačios sudėties, „ready“ ir albumo dabartinės epochos (D-129). Ar
 * svečias apskritai gali atsisiųsti, tikrina kviečiantysis (GalleryAccess).
 */
final class ZipOffer
{
    public function __construct(private readonly ZipPlanner $planner) {}

    /**
     * @return list<array{bytes: int, files: int, part: ZipPart|null}> albumo tvarka; part null – dar ruošiama
     */
    public function of(Album $album): array
    {
        $ready = ZipPart::query()
            ->where('album_id', $album->id)
            ->where('epoch', (int) $album->epoch)
            ->where('state', ZipPartState::Ready)
            ->get()
            ->keyBy(fn (ZipPart $row) => $row->number.'-'.$row->manifest_hash);

        return array_map(fn (PlannedPart $planned) => [
            'bytes' => $planned->bytes(),
            'files' => count($planned->files),
            'part' => $ready->get($planned->number.'-'.$planned->manifestHash()),
        ], $this->planner->plan($album));
    }
}
