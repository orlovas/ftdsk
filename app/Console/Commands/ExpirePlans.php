<?php

namespace App\Console\Commands;

use App\Services\PlanExpirer;
use Illuminate\Console\Command;

/**
 * Kasdien (D-327): pasibaigusį ftdsk+ perkelia į Free ir siunčia laiškus prieš pabaigą (30 ir 7 dienos) ir pabaigos dieną (D-456).
 */
class ExpirePlans extends Command
{
    protected $signature = 'ftdsk:expire-plans';

    protected $description = 'Perkelia pasibaigusį ftdsk+ į Free ir išsiunčia laiškus prieš pabaigą (30, 7 d.) ir pabaigos dieną';

    public function handle(PlanExpirer $expirer): int
    {
        $expired = $expirer->expire();
        $queued = $expirer->notify();

        $this->line('expired: '.$expired.', notices queued: '.$queued);

        return self::SUCCESS;
    }
}
