<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\PhotoTransitions;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Pastato apdorojimo užduotis nuotraukoms, kurios „processing“ būsenoje jau seniai, bet užduoties neturi:
 * pavyzdžiui, įkeltoms prieš atsirandant apdorojimui arba kai užduotis dingo iš eilės. Saugu kartoti:
 * apdorotos nuotraukos užduotis praleidžia, o gyvos užduoties antra nestatoma (ShouldBeUnique).
 * Su --failed „failed“ nuotraukos grąžinamos į apdorojimą (rankiniu būdu, po konfigūracijos pakeitimo).
 * Pagal tvarkaraštį kas kelias minutes (routes/console.php).
 */
class ProcessPending extends Command
{
    protected $signature = 'ftdsk:process-pending
        {--older-than= : kiek minučių nuotrauka turi būti išbuvusi „processing“ (numatyta ftdsk.processing.stuck_after_minutes)}
        {--failed : vietoj to grąžinti į apdorojimą visas apdorojant nepavykusias nuotraukas (--older-than čia netaikomas)}';

    protected $description = 'Pastato apdorojimo užduotis užstrigusioms nuotraukoms';

    public function handle(PhotoTransitions $transitions): int
    {
        if ($this->option('failed')) {
            return $this->retryFailed($transitions);
        }

        $olderThan = $this->option('older-than') ?? config('ftdsk.processing.stuck_after_minutes');
        $count = 0;

        Photo::query()
            ->where('status', PhotoStatus::Processing)
            ->whereNull('deleted_at')
            ->where('updated_at', '<=', Carbon::now()->subMinutes((int) $olderThan))
            ->chunkById(200, function ($photos) use (&$count): void {
                foreach ($photos as $photo) {
                    // Užduotis gali būti nepastatyta, jei ta pačiai nuotraukai dar galioja ShouldBeUnique užraktas:
                    // skaičius yra bandymų pastatyti skaičius.
                    ProcessPhoto::dispatch($photo->id);
                    $count++;
                }
            });

        if ($count > 0) {
            // Užstrigimas yra signalas: darbuotojai neveikia arba užduotys dingsta (D-051 perspėjimai atsiras PR 6).
            Log::warning('Stuck photos found, jobs dispatched.', ['count' => $count, 'older_than_minutes' => (int) $olderThan]);
        }

        $this->line('queued: '.$count);

        return self::SUCCESS;
    }

    private function retryFailed(PhotoTransitions $transitions): int
    {
        $count = 0;

        Photo::query()
            ->where('status', PhotoStatus::Failed)
            ->whereNull('deleted_at')
            ->whereNotNull('bytes')
            ->chunkById(200, function ($photos) use (&$count, $transitions): void {
                foreach ($photos as $photo) {
                    $transitions->retryFailed($photo);
                    $count++;
                }
            });

        $this->line('requeued failed: '.$count);

        return self::SUCCESS;
    }
}
