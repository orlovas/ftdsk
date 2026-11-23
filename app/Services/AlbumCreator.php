<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Account;
use App\Models\Album;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class AlbumCreator
{
    private const MAX_ATTEMPTS = 20;

    /**
     * Sukuria albumo juodraštį. Adreso dalis (slug) žinoma nuo pat pradžių (D-074), paskyroje nesikartoja ir
     * turi atsitiktinę uodegą (D-138). Albumas atidarytas nuorodai (D-137).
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
                'access_mode' => AccessMode::Open,
            ]);
        });
    }

    private function freeSlug(Account $account, string $title): string
    {
        $base = rtrim(Str::limit(Str::slug($title, language: 'lt'), (int) config('ftdsk.albums.slug_base_length'), ''), '-');

        if ($base === '') {
            $base = 'albumas';
        }

        // Ribotas bandymų skaičius: sugedusi konfigūracija (pvz. viena raidė abėcėlėje) neturi kabinti užklausos amžinai.
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $slug = $base.'-'.$this->randomTail();

            if (! $account->albums()->where('slug', $slug)->exists()) {
                return $slug;
            }
        }

        throw new RuntimeException('Nepavyko parinkti laisvo galerijos adreso.');
    }

    private function randomTail(): string
    {
        $alphabet = (string) config('ftdsk.albums.slug_suffix_alphabet');
        $tail = '';

        for ($i = 0; $i < (int) config('ftdsk.albums.slug_suffix_length'); $i++) {
            $tail .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $tail;
    }
}
