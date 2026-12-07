<?php

namespace App\Admin;

use Illuminate\Support\Facades\DB;

/**
 * Eilių gylis (C4 ir E1): kiek užduočių yra kiekvienoje eilėje (visos jobs eilutės, įskaitant vykdomas ir atidėtas).
 * Tik skaičiai pagal eilės vardą, be payload.
 */
final class QueueDepths
{
    /**
     * @return array<string, int>
     */
    public static function counts(): array
    {
        $rows = DB::table('jobs')
            ->select(['queue'])
            ->selectRaw('count(*) as depth')
            ->groupBy('queue')
            ->orderBy('queue')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row->queue] = (int) $row->depth;
        }

        return $counts;
    }
}
