<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Album;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AlbumCreator
{
    private const SLUG_LENGTH = 80;

    /**
     * Sukuria albumo juodraštį. Adreso dalis (slug) žinoma nuo pat pradžių (D-074)
     * ir paskyroje nesikartoja.
     */
    public function createDraft(Account $account, string $title): Album
    {
        return DB::transaction(function () use ($account, $title): Album {
            // Paskyros eilutė užrakinama, kad du vienalaikiai kūrimai negautų to paties slug.
            Account::query()->lockForUpdate()->findOrFail($account->id);

            return Album::query()->create([
                'account_id' => $account->id,
                'title' => $title,
                'slug' => $this->freeSlug($account, $title),
            ]);
        });
    }

    private function freeSlug(Account $account, string $title): string
    {
        $base = rtrim(Str::limit(Str::slug($title, language: 'lt'), self::SLUG_LENGTH, ''), '-');

        if ($base === '') {
            $base = 'albumas';
        }

        $taken = $account->albums()
            ->where('slug', 'like', $base.'%')
            ->pluck('slug')
            ->flip();

        if (! $taken->has($base)) {
            return $base;
        }

        for ($n = 2; ; $n++) {
            if (! $taken->has($base.'-'.$n)) {
                return $base.'-'.$n;
            }
        }
    }
}
