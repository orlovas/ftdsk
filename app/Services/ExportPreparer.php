<?php

namespace App\Services;

use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Jobs\SendExportReady;
use App\Models\AccountExport;
use App\Models\Album;
use App\Models\ZipPart;
use App\Storage\ExportKey;
use App\Storage\OriginalStore;
use App\Zip\ZipOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Paruošia laukiantį eksportą (D-450): ZIP dalys – tos pačios, kurias gauna svečiai. Jas stato ftdsk:reconcile-zips,
 * todėl čia tik laukiama, kol paruoštos visų albumų; tada įrašomas duomenų failas ir fotografui siunčiamas laiškas.
 */
final class ExportPreparer
{
    public function __construct(
        private readonly ZipOffer $offer,
        private readonly ExportManifest $manifest,
        private readonly OriginalStore $originals,
    ) {}

    /**
     * Albumai, kurių failai įeina į eksportą: ne šiukšlinėje, neužblokuoti (D-272) ir su bent viena matoma nuotrauka.
     *
     * @return Builder<Album>
     */
    public static function albums(string $accountId): Builder
    {
        return Album::query()->where('account_id', $accountId)
            ->whereNull('trashed_at')->whereNull('blocked_at')
            ->has('visiblePhotos')
            ->orderBy('id');
    }

    /**
     * @return bool ar eksportas paruoštas; false – dar laukia
     */
    public function prepare(AccountExport $export): bool
    {
        if ($this->waits($export)) {
            return false;
        }

        $key = $this->store($export);

        return DB::transaction(function () use ($export, $key): bool {
            // Sąlyga „dar neparuoštas“: rankinis paleidimas kartu su tvarkaraščiu nepaskelbia to paties eksporto dukart.
            $locked = AccountExport::query()->whereKey($export->id)->whereNull('ready_at')->lockForUpdate()->first();

            if ($locked !== null) {
                $now = Carbon::now();
                $locked->forceFill([
                    'manifest_key' => $key,
                    'ready_at' => $now,
                    'expires_at' => $now->copy()->addDays((int) config('ftdsk.export.link_days')),
                ])->save();

                // Toje pačioje transakcijoje (eilė – duomenų bazėje): „paruošta“ be laiško fotografas nesužinotų.
                SendExportReady::dispatch($locked->id);
            }

            return true;
        });
    }

    /**
     * Nuo pigiausios patikros. Neapdorota nuotrauka plane dar nematoma, todėl vien ZipOffer sakytų „viskas yra“, o fotografas
     * gautų nepilną archyvą: pirma laukiama, kol nurims visi albumai, ir nepaskelbti.
     */
    private function waits(AccountExport $export): bool
    {
        $kept = Album::query()->where('account_id', $export->account_id)->whereNull('trashed_at')->whereNull('blocked_at');

        if ((clone $kept)->whereNotIn('id', (clone $kept)->settled()->select('id'))->exists()
            || self::albums($export->account_id)->whereNull('published_at')->exists()
            || ZipPart::query()->whereIn('album_id', (clone $kept)->select('id'))
                ->where('variant', ZipVariant::Original)->where('state', ZipPartState::Building)
                ->whereRelation('album', 'epoch', '=', DB::raw('zip_parts.epoch'))->exists()) {
            return true;
        }

        foreach (self::albums($export->account_id)->lazyById(20) as $album) {
            if (in_array(null, array_column($this->offer->of($album), 'part'), true)) {
                return true;
            }
        }

        return false;
    }

    private function store(AccountExport $export): string
    {
        // tmpfile() failą ištrina pati, kai jis uždaromas, ir po klaidos.
        $file = tmpfile();
        $path = $file === false ? null : stream_get_meta_data($file)['uri'] ?? null;

        if ($file === false || $path === null) {
            throw new RuntimeException('No temporary file for the export data.');
        }

        $this->manifest->write($export->account, $file);
        fflush($file);
        $key = new ExportKey($export);
        $this->originals->writeExport($key, $path);

        return $key->value;
    }
}
