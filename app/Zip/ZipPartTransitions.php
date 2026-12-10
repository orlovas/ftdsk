<?php

namespace App\Zip;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Models\Album;
use App\Models\ZipPart;
use App\Storage\ZipKey;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kur atsiranda ZIP dalies eilutė ir keičiama jos būsena.
 *
 * building → ready (sudaryta); building arba ready → stale (albumo sudėtis pasikeitė); sudarytojas – tik
 * building → stale; stale → building (sudėtis grįžo į ankstesnę); bet kuri → deleted (pakeitus slaptažodį).
 * Kiekvienas perėjimas – viena užklausa su senąja būsena sąlygoje: jei dalį tuo metu pakeitė kitas procesas, tai
 * neperrašoma.
 */
final class ZipPartTransitions
{
    /**
     * Nauja „building“ eilutė albumo epochoje (albumas turi būti ką tik perskaitytas). Raktą duoda ZipKey – tą patį
     * tikrina sudarytojas. Programoje kviečia tik ZipReconciler, užrakinęs albumo eilutę.
     */
    public function create(Album $album, PlannedPart $planned): ZipPart
    {
        $hash = $planned->manifestHash();

        $part = new ZipPart;
        $part->album_id = $album->id;
        $part->number = $planned->number;
        $part->manifest_hash = $hash;
        $part->variant = ZipVariant::Original;
        $part->key = (new ZipKey($album, $planned->number, $hash, ZipVariant::Original))->value;
        $part->bytes = $planned->bytes();
        $part->files = count($planned->files);
        $part->first_seq = $planned->firstSeq();
        $part->last_seq = $planned->lastSeq();
        $part->epoch = (int) $album->epoch;
        $part->state = ZipPartState::Building;
        $part->save();

        return $part;
    }

    public function markReady(ZipPart $part): void
    {
        $this->move($part, [ZipPartState::Building], ZipPartState::Ready);
    }

    /**
     * Sudarytojas nebeturi ko sudaryti. „ready“ neliečiama: ją galėjo ką tik pažymėti kitas to paties paleidimas.
     */
    public function cancelBuild(ZipPart $part): void
    {
        $this->move($part, [ZipPartState::Building], ZipPartState::Stale);
    }

    public function markStale(ZipPart $part): void
    {
        $this->move($part, [ZipPartState::Building, ZipPartState::Ready], ZipPartState::Stale);
    }

    /**
     * Ta pati sudėtis vėl albume: eilutė naudojama iš naujo (antros tokios neleidžia unikalumo raktas). Jei objektas
     * saugykloje jau yra, sudarytojas jo nebekelia. Įkėlimo eilės numeriai į sudėties maišą neįeina, todėl
     * perrašomi iš dabartinio plano.
     */
    public function rebuild(ZipPart $part, PlannedPart $planned): void
    {
        $this->move($part, [ZipPartState::Stale], ZipPartState::Building, [
            'first_seq' => $planned->firstSeq(),
            'last_seq' => $planned->lastSeq(),
        ]);
    }

    /**
     * Išsaugojus nuolatinį slaptažodį (D-129): albumo epocha padidėja, visos jo dalys tampa „deleted“. Iš saugyklos
     * nieko netrinama. Epocha didinama pirma: albumo eilutės užraktas sulaiko ZipReconciler, kol dalys pažymimos, o
     * anksčiau pradėjusio sulyginimo sukurtas eilutes pasiekia antroji užklausa. Jei toje pačioje transakcijoje albumas
     * jau keistas, kviečiantysis pirma užrakina paskyrą (AlbumAccessController).
     */
    public function revoke(Album $album): void
    {
        DB::transaction(function () use ($album): void {
            Album::query()->whereKey($album->id)->increment('epoch');
            ZipPart::query()
                ->where('album_id', $album->id)
                ->where('state', '!=', ZipPartState::Deleted)
                ->update(['state' => ZipPartState::Deleted]);
        });
    }

    /**
     * @param  list<ZipPartState>  $from
     * @param  array<string, int>  $changes
     */
    private function move(ZipPart $part, array $from, ZipPartState $to, array $changes = []): void
    {
        ZipPart::query()->whereKey($part->id)->whereIn('state', $from)->update(['state' => $to] + $changes);
    }
}
