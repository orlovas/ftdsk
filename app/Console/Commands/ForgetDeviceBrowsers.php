<?php

namespace App\Console\Commands;

use App\Models\DeviceSession;
use Illuminate\Console\Command;

/**
 * Atjungto ar dėl nenaudojimo nebegaliojančio įrenginio naršyklės eilutė ištrinama: /privatumas žada ją saugoti, kol įrenginys
 * prijungtas. Eilutės lieka: iš jų sprendžiama, ar registracija patvirtinta (Account::awaitsVerification) ir ar pakvietimas dar
 * galioja (Invite::status), o last_seen_at – kada paskyra naudota paskutinį kartą (sąlygų 7.3 punktas).
 * Komanda, o ne revoke(): įrenginiai atjungiami keliose vietose, o nenaudojami nustoja galioti be jokio įrašo.
 */
class ForgetDeviceBrowsers extends Command
{
    protected $signature = 'ftdsk:forget-device-browsers';

    protected $description = 'Ištrina atjungtų įrenginių naršyklės duomenis';

    public function handle(): int
    {
        $forgotten = DeviceSession::query()
            ->whereNotNull('user_agent')
            ->whereNotIn('id', DeviceSession::query()->active()->select('id'))
            ->update(['user_agent' => null]);

        $this->line('forgotten: '.$forgotten);

        return self::SUCCESS;
    }
}
