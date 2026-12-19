<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // D-481 (plečia D-269): kas aktyvavo pakvietimą su ftdsk+ (beta testuotojai taip pat), kainą išlaiko iki 2030-03-31.
        // „Aktyvavo“ – pakvietimas turi bent vieną įrenginį (device_sessions.invite_id). Rezervuotas, bet neaktyvuotas
        // pakvietimas garantiją gauna aktyvuojant (InviteActivator). Jau turimos datos nekeičiamos, todėl migraciją
        // galima paleisti pakartotinai. Data čia įrašyta tiesiai, ne iš config: migracija nepriklauso nuo vėlesnių config pakeitimų.
        DB::table('accounts')
            ->whereNull('price_locked_until')
            ->whereIn('id', DB::table('invites')
                ->select('invites.account_id')
                ->where('invites.plan', 'plus')
                ->whereNotNull('invites.account_id')
                ->whereExists(fn ($devices) => $devices->selectRaw('1')
                    ->from('device_sessions')
                    ->whereColumn('device_sessions.invite_id', 'invites.id')))
            ->update(['price_locked_until' => '2030-03-31']);
    }

    public function down(): void
    {
        // Duomenų migracija: kas gavo garantiją šia migracija, o kas aktyvuojant, atskirti nebegalima; stulpelį pašalina
        // create_billing_tables.down().
    }
};
