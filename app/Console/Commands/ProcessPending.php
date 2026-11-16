<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Pastato apdorojimo užduotis nuotraukoms, kurios „processing“ būsenoje jau seniai, bet užduoties neturi:
 * pavyzdžiui, įkeltoms prieš atsirandant apdorojimui arba kai užduotis dingo iš eilės. Saugu kartoti:
 * apdorotos nuotraukos užduotis praleidžia.
 */
class ProcessPending extends Command
{
    protected $signature = 'ftdsk:process-pending {--older-than=15 : kiek minučių nuotrauka turi būti išbuvusi „processing“}';

    protected $description = 'Pastato apdorojimo užduotis užstrigusioms nuotraukoms';

    public function handle(): int
    {
        $count = 0;

        Photo::query()
            ->where('status', PhotoStatus::Processing)
            ->whereNull('deleted_at')
            ->where('updated_at', '<=', Carbon::now()->subMinutes((int) $this->option('older-than')))
            ->chunkById(200, function ($photos) use (&$count): void {
                foreach ($photos as $photo) {
                    ProcessPhoto::dispatch($photo->id);
                    $count++;
                }
            });

        $this->line('queued: '.$count);

        return self::SUCCESS;
    }
}
