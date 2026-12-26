<?php

namespace App\Console\Commands;

use App\Alerts\AlertSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Išleidimas (docker/prod/deploy.sh) praneša, kad pagrindinis adresas veikia, bet www, galerijų domenas arba fotografo subdomenas – ne.
 * Išleidimas dėl to neatmetamas (Q-110): kitaip sertifikato ar DNS klaida sustabdytų ir skubų taisymą.
 */
class WarnNames extends Command
{
    protected $signature = 'ftdsk:warn-names';

    protected $description = 'Įrašo į žurnalą ir praneša, kad po išleidimo neatsako www, galerijų domenas arba subdomenas';

    public function handle(AlertSender $sender): int
    {
        $message = 'ftdsk: released, but www, the gallery domain or a photographer subdomain does not answer. Check TLS_MODE, caddy.env and DNS.';

        Log::warning($message);

        if (! $sender->send($message, 'Names warning alert not delivered.')) {
            $this->error('not sent, see the log');

            return self::FAILURE;
        }

        $this->line('sent');

        return self::SUCCESS;
    }
}
