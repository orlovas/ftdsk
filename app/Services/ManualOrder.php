<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Photo;
use App\Support\PhotoOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rankinės tvarkos įrašymas (D-367), bendras kabinetui ir API. Rašoma neliečiant photos.updated_at: nuo jo priklauso
 * Album::settled().
 */
final class ManualOrder
{
    /**
     * @param  Collection<int, string>  $ids  perrašomų nuotraukų id nauja tvarka
     */
    public function save(Album $album, Collection $ids): void
    {
        DB::transaction(function () use ($album, $ids): void {
            foreach ($ids->values() as $index => $id) {
                Photo::query()->whereKey($id)->toBase()->update(['position' => $index + 1]);
            }

            Album::query()->whereKey($album->id)->update(['sort_mode' => PhotoOrder::MANUAL]);
        });
    }
}
