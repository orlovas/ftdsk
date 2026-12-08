<?php

namespace App\Console\Commands;

use App\Models\EmailChangeRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * El. pašto keitimo prašymai senesni nei email_change.keep_days ištrinami (D-306): nuoroda galioja 24 val., o istorija –
 * action_log. Paleidžia tvarkaraštis kasdien.
 */
class PruneEmailChanges extends Command
{
    protected $signature = 'ftdsk:prune-email-changes';

    protected $description = 'Ištrina senus el. pašto keitimo prašymus';

    public function handle(): int
    {
        $deleted = EmailChangeRequest::query()
            ->where('created_at', '<', Carbon::now()->subDays((int) config('ftdsk.email_change.keep_days')))
            ->delete();

        $this->line('deleted '.$deleted.' request(s)');

        return self::SUCCESS;
    }
}
