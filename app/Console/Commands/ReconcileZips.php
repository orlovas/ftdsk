<?php

namespace App\Console\Commands;

use App\Jobs\BuildZipPart;
use App\Models\Album;
use App\Zip\ZipReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sulygina visų paskelbtų albumų ZIP dalis su jų sudėtimi (žr. ZipReconciler) ir „building“ dalims pastato
 * sudarymo užduotis. Pagal tvarkaraštį kas kelias minutes (routes/console.php).
 */
class ReconcileZips extends Command
{
    protected $signature = 'ftdsk:reconcile-zips';

    protected $description = 'Sulygina ZIP dalis su albumų sudėtimi ir pastato jų sudarymo užduotis';

    public function handle(ZipReconciler $reconciler): int
    {
        $albums = 0;
        $building = 0;
        $failed = 0;

        Album::query()
            ->published()
            ->chunkById(100, function ($chunk) use ($reconciler, &$albums, &$building, &$failed): void {
                foreach ($chunk as $album) {
                    $albums++;

                    try {
                        foreach ($reconciler->reconcile($album) as $part) {
                            $building++;

                            // Antra užduotis tai pačiai daliai nestatoma, kol pirmoji gyva (ShouldBeUnique).
                            if (! BuildZipPart::paused($part->id)) {
                                BuildZipPart::dispatch($part->id);
                            }
                        }
                    } catch (Throwable $exception) {
                        // Vieno albumo klaida neturi palikti kitų be ZIP; ji įrašoma, o komanda baigiasi klaida.
                        Log::error('ZIP reconciliation failed.', ['album' => $album->id, 'exception' => $exception]);
                        $failed++;
                    }
                }
            });

        $this->line('albums: '.$albums.', building: '.$building.', failed: '.$failed);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
