<?php

namespace App\Console\Commands;

use App\Enums\Plan;
use App\Rules\PhotographerSlug;
use App\Services\InviteIssuer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateInvite extends Command
{
    protected $signature = 'ftdsk:invite
        {--plan=free : Tarifas: free arba plus}
        {--days= : Kiek dienų galioja nuoroda (numatyta – iš config/ftdsk.php)}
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

        $slug = $this->option('slug');

        if ($slug === null) {
            // Į klaidų srautą: CI ir skriptai ima nuorodą iš standartinės išvesties.
            $this->output->getErrorStyle()->warning(__('ftdsk.slug.missing'));
        } else {
            $validator = Validator::make(
                ['slug' => $slug],
                ['slug' => [new PhotographerSlug, 'unique:accounts,slug']],
                ['slug.unique' => __('ftdsk.slug.taken')],
            );

            if ($validator->fails()) {
                $this->error($validator->errors()->first('slug'));

                return self::FAILURE;
            }
        }

        $issued = $issuer->issue($plan, $days === null ? null : (int) $days, $slug === null ? null : (string) $slug);

        $this->line(route('invite.show', ['token' => $issued['token']]));

        return self::SUCCESS;
    }
}
