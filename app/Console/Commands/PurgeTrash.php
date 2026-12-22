<?php

namespace App\Console\Commands;

use App\Alerts\AlertSender;
use App\Services\TrashPurger;
use Illuminate\Console\Command;

/**
 * Fiziškai ištrina tai, kas šiukšlinėje išbuvo terminą (D-358). Pagal tvarkaraštį kartą per parą. Be
 * FTDSK_TRASH_PURGE=true iš šiukšlinės netrinama nieko; pasenusios duomenų bazės kopijos (D-365) ir pasibaigusių eksportų
 * duomenų failai (D-502) trinami visada.
 * --dry-run tik suskaičiuoja.
 */
class PurgeTrash extends Command
{
    protected $signature = 'ftdsk:purge-trash {--dry-run : tik parodyti, kiek būtų ištrinta}';

    protected $description = 'Fiziškai ištrina pasenusį šiukšlinės turinį';

    public function handle(TrashPurger $purger, AlertSender $alerts): int
    {
        if ((bool) $this->option('dry-run')) {
            $pending = $purger->pending();
            $this->line('would erase – photos: '.$pending['photos'].', RAW files: '.$pending['raw'].', galleries: '.$pending['albums'].', database dumps: '.$pending['dumps'].', exports: '.$pending['exports']);

            return self::SUCCESS;
        }

        // Pirma eksportai: nuotraukų ar antros saugyklos klaidos jų neturi stabdyti.
        $exports = $purger->purgeExports();

        if (! (bool) config('ftdsk.trash.purge_enabled')) {
            $result = $purger->rotateDumps();
            $this->warn('erasing is off (FTDSK_TRASH_PURGE=false), nothing erased from the trash; database dumps: '.$result['dumps'].', exports: '.$exports['exports'].'; failed: '.($result['failed'] + $exports['failed']));
        } else {
            $result = $purger->purge();
            $this->line('erased – photos: '.$result['photos'].', RAW files: '.$result['raw'].', galleries: '.$result['albums'].', database dumps: '.$result['dumps'].', exports: '.$exports['exports'].'; failed: '.($result['failed'] + $exports['failed']));
        }

        $failed = $result['failed'] + $exports['failed'];

        if ($failed === 0) {
            return self::SUCCESS;
        }

        // Tylus gedimas reikštų neįvykdytą pažadą ištrinti: operatorius turi sužinoti. Be vardų – tik skaičius.
        $alerts->send('ftdsk: trash purge failed for '.$failed.' item(s), of them exports: '.$exports['failed'].'. See the log.', 'Trash purge alert not delivered.', ['failed' => $failed]);

        return self::FAILURE;
    }
}
