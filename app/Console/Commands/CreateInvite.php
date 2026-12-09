<?php

namespace App\Console\Commands;

use App\Enums\Plan;
use App\Services\InviteIssuer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateInvite extends Command
{
    protected $signature = 'ftdsk:invite
        {--plan=free : Tarifas: free arba plus}
        {--days= : Kiek dienų galioja nuoroda (numatyta – iš config/ftdsk.php)}
        {--until= : Kada baigiasi ftdsk+ (YYYY-MM-DD); be šio – ftdsk.plan.default_until. Free pakvietimui nenaudojama}
        {--slug= : Fotografo adreso dalis ftd.sk/{slug}/… Be jos paskyra negalės skelbti galerijų}';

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

        $until = null;

        if ($this->option('until') !== null) {
            try {
                $parsed = Carbon::createFromFormat('!Y-m-d', (string) $this->option('until'));
            } catch (Throwable) {
                $parsed = null;
            }

            // Data turi būti tikra (2031-02-31 nepraeina) ir dienos pabaiga – ateityje (šiandien dar galima).
            if (! $parsed instanceof Carbon || $parsed->format('Y-m-d') !== (string) $this->option('until') || $parsed->copy()->endOfDay()->isPast()) {
                $this->error('--until turi būti ateities data formatu YYYY-MM-DD.');

                return self::FAILURE;
            }

            $until = $parsed->endOfDay();
        }

        $slug = $this->option('slug');

        if ($slug === null) {
            // Į klaidų srautą: CI ir skriptai ima nuorodą iš standartinės išvesties.
            $this->output->getErrorStyle()->warning(__('ftdsk.slug.missing'));
        }

        try {
            $issued = $issuer->issue($plan, $days === null ? null : (int) $days, $slug === null ? null : (string) $slug, $until);
        } catch (ValidationException $e) {
            $this->error((string) $e->validator->errors()->first('slug'));

            return self::FAILURE;
        }

        $this->line(route('invite.show', ['token' => $issued['token']]));

        return self::SUCCESS;
    }
}
