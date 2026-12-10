<?php

namespace App\Zip;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Models\Album;
use App\Models\ZipPart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sulygina vieno paskelbto albumo ZIP dalių eilutes su tuo, kas albume dabar (ZipPlanner).
 *
 * Dalis, kurios sudėties nebėra, pažymima „stale“ iš karto. Naujos dalys atsiranda (ar „stale“ grįžta) ir sudaryti
 * siūlomos tik albumui nurimus (Album::settled): kitaip įkėlimo metu kas kelias minutes susidarytų naujas objektas
 * iki 3,5 GiB, o iš saugyklos jie netrinami (2 invariantas). Kitos epochos eilučių čia neliečiama.
 */
final class ZipReconciler
{
    public function __construct(
        private readonly ZipPlanner $planner,
        private readonly ZipPartTransitions $parts,
    ) {}

    /**
     * @return Collection<int, ZipPart> dalys, kurias dabar reikia sudaryti
     */
    public function reconcile(Album $album): Collection
    {
        return DB::transaction(function () use ($album): Collection {
            // Albumo eilutė užrakinama ir perskaitoma iš naujo: kitas sulyginimas ir epochos keitimas (D-129) palauks.
            // Ne „for update“: tas sustabdytų ir naujų nuotraukų įrašymą (išorinio rakto patikra).
            $album = Album::query()->published()->lock('for no key update')->find($album->id);

            if ($album === null) {
                return new Collection;
            }

            $planned = [];

            // Abi rūšys (WS2): originalai ir web dydis. identity() jas skiria.
            foreach (ZipVariant::cases() as $variant) {
                foreach ($this->planner->plan($album, $variant) as $part) {
                    $planned[$part->identity()] = $part;
                }
            }

            $rows = $this->rows($album)->get()->keyBy(fn (ZipPart $row) => $row->identity());

            foreach ($rows as $identity => $row) {
                if (! isset($planned[$identity])) {
                    $this->parts->markStale($row);
                }
            }

            // Klausiama po plano: jei per tą laiką kas nors pasikeitė, naujos dalys palauks kito karto.
            if (! Album::query()->whereKey($album->id)->settled()->exists()) {
                return new Collection;
            }

            foreach ($planned as $identity => $part) {
                $row = $rows->get($identity);

                if ($row === null) {
                    $this->parts->create($album, $part);
                } else {
                    $this->parts->rebuild($row, $part);
                }
            }

            // Originalai statomi pirmi („original“ < „web“): darbuotojas vienas.
            return $this->rows($album)->where('state', ZipPartState::Building)->orderBy('variant')->orderBy('number')->get();
        });
    }

    /**
     * @return Builder<ZipPart>
     */
    private function rows(Album $album): Builder
    {
        return ZipPart::query()->ofCurrentEpoch($album);
    }
}
