<?php

namespace App\Support;

use App\Enums\PhotoStatus;
use App\Models\Album;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Albumo svečių širdelės: puslapiui „Svečiai“ ir fotografo albumo ekranui. Nieko nekeičia.
 */
final class MarkedPhotos
{
    /**
     * Svečių širdelės: failų vardai (be aplankų – pagal juos fotografas ieško savo kataloge), kiek galioja ir kiek
     * ištrinta. Eilutės po vieną, ne modeliai: šimtų svečių širdelės netilptų į atmintį. Skaičiuojama taip pat kaip
     * svečiui ir laiške – nepavykęs apdoroti failas neįeina.
     *
     * @return array<string, array{names: string, count: int, deleted: int}>
     */
    public static function byGuest(Album $album): array
    {
        $rows = DB::table('guest_marks')->join('photos', 'photos.id', '=', 'guest_marks.photo_id')
            ->whereIn('guest_marks.guest_id', $album->guests()->select('id'))
            ->where(fn (Builder $query) => $query->whereNotNull('photos.deleted_at')
                ->orWhereIn('photos.status', PhotoStatus::stored()))
            ->orderBy('photos.uploaded_seq')
            ->select(['guest_marks.guest_id', 'photos.original_name', 'photos.deleted_at'])
            ->cursor();

        $marked = [];

        foreach ($rows as $row) {
            $marked[$row->guest_id] ??= ['names' => '', 'count' => 0, 'deleted' => 0];

            if ($row->deleted_at !== null) {
                $marked[$row->guest_id]['deleted']++;

                continue;
            }

            $marked[$row->guest_id]['names'] .= ($marked[$row->guest_id]['count']++ === 0 ? '' : ', ').basename($row->original_name);
        }

        return $marked;
    }

    /**
     * Kiek svečių pažymėjo kiekvieną nuotrauką – viena užklausa visam albumui.
     *
     * @return array<string, int> nuotraukos id => svečių skaičius
     */
    public static function hearts(Album $album): array
    {
        return DB::table('guest_marks')->whereIn('guest_id', $album->guests()->select('id'))
            ->groupBy('photo_id')->selectRaw('photo_id, count(*) as guests')
            ->pluck('guests', 'photo_id')->map(fn ($guests): int => (int) $guests)->all();
    }
}
