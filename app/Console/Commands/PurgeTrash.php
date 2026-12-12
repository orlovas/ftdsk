<?php

namespace App\Console\Commands;

use App\Alerts\AlertChannel;
use App\Services\TrashPurger;
use Illuminate\Console\Command;

/**
 * Fiziškai ištrina tai, kas šiukšlinėje išbuvo terminą (D-358). Pagal tvarkaraštį kartą per parą. Be
 * FTDSK_TRASH_PURGE=true iš šiukšlinės netrinama nieko; pasenusios duomenų bazės kopijos trinamos visada (D-365).
 * --dry-run tik suskaičiuoja.
 */
class PurgeTrash extends Command
{
    protected $signature = 'ftdsk:purge-trash {--dry-run : tik parodyti, kiek būtų ištrinta}';

    protected $description = 'Fiziškai ištrina pasenusį šiukšlinės turinį';

    public function handle(TrashPurger $purger, AlertChannel $alerts): int
    {
        if ((bool) $this->option('dry-run')) {
            $pending = $purger->pending();
            $this->line('would erase – photos: '.$pending['photos'].', RAW files: '.$pending['raw'].', galleries: '.$pending['albums'].', database dumps: '.$pending['dumps']);

            return self::SUCCESS;
        }

        if (! (bool) config('ftdsk.trash.purge_enabled')) {
            $result = $purger->rotateDumps();
            $this->warn('erasing is off (FTDSK_TRASH_PURGE=false), nothing erased from the trash; database dumps: '.$result['dumps'].'; failed: '.$result['failed']);
        } else {
            $result = $purger->purge();
            $this->line('erased – photos: '.$result['photos'].', RAW files: '.$result['raw'].', galleries: '.$result['albums'].', database dumps: '.$result['dumps'].'; failed: '.$result['failed']);
        }

        if ($result['failed'] === 0) {
            return self::SUCCESS;
        }

        // Tylus gedimas reikštų neįvykdytą pažadą ištrinti: operatorius turi sužinoti. Be vardų – tik skaičius.
        $alerts->send('ftdsk: trash purge failed for '.$result['failed'].' item(s), see the log.');

        return self::FAILURE;
    }
}
