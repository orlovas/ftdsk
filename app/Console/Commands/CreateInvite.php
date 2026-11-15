<?php

namespace App\Console\Commands;

use App\Enums\Plan;
use App\Services\InviteIssuer;
use Illuminate\Console\Command;

class CreateInvite extends Command
{
    protected $signature = 'ftdsk:invite
        {--plan=free : Tarifas: free arba plus}
        {--days= : Kiek dienų galioja nuoroda (numatyta – iš config/ftdsk.php)}';

    protected $description = 'Sukuria pakvietimą ir išspausdina nuorodą';

    public function handle(InviteIssuer $issuer): int
    {
        $plan = Plan::tryFrom((string) $this->option('plan'));

        if ($plan === null) {
            $this->error('Nežinomas tarifas. Galimi: free, plus.');

            return self::FAILURE;
        }

        $days = $this->option('days');

        if ($days !== null && (! ctype_digit((string) $days) || (int) $days < 1)) {
            $this->error('--days turi būti teigiamas sveikasis skaičius.');

            return self::FAILURE;
        }

        $issued = $issuer->issue($plan, $days === null ? null : (int) $days);

        $this->line(route('invite.show', ['token' => $issued['token']]));

        return self::SUCCESS;
    }
}
