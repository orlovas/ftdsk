<?php

namespace App\Services;

use App\Models\Account;
use App\Models\LoginToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nepatvirtintų registracijų valymas (D-316, G3): paskyra, kurios el. paštas nepatvirtintas daugiau nei register.unverified_days
 * dienų, ištrinama ir jos adresas (vardas) atsilaisvina. Ištrinama tik tokia, kuri nė karto neturėjo įrenginio (atšaukti
 * taip pat skaičiuojami) ir nėra su kvietimu: tai Account::awaitsVerification(), tikrinama iš naujo po paskyros užrakto,
 * kad nuoroda, atidaryta tuo pačiu metu (LoginLinkActivator užrakina tą pačią eilutę), laimėtų.
 *
 * Paskyra, kuriai per paskutinę parą išduota nuoroda (žmogus bando prisijungti), šį kartą paliekama: ištrinama kitą naktį,
 * bet ne ilgiau nei register.unverified_max_days nuo sukūrimo (D-415).
 *
 * Paskyra su albumu ar el. pašto keitimo prašymu neliečiama: tokios neturėtų būti (be įrenginio albumo nesukursi), todėl
 * jos tik skaičiuojamos ir perspėjamos. Trinamos duomenų bazės eilutės – paskyra ir jos login_tokens; saugyklų tai neliečia.
 * action_log eilutės lieka (jos nekeičiamos ir netrinamos, D-205): jose tik paskyros id, be el. pašto, vardo ir IP.
 */
final class RegistrationPruner
{
    /**
     * @return array{deleted: int, kept: int} ištrinta ir palikta (turi albumų ar el. pašto keitimo prašymų)
     */
    public function prune(): array
    {
        $before = Carbon::now()->subDays((int) config('ftdsk.register.unverified_days'));
        $maxAge = Carbon::now()->subDays((int) config('ftdsk.register.unverified_max_days'));
        $deleted = 0;
        $kept = 0;

        Account::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<', $before)
            ->whereDoesntHave('invite')
            ->whereDoesntHave('deviceSessions')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (string $id) use ($before, $maxAge, &$deleted, &$kept): void {
                $removed = $this->remove($id, $before, $maxAge);

                if ($removed === true) {
                    $deleted++;
                } elseif ($removed === false) {
                    $kept++;
                }
            });

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    /**
     * @return bool|null true – ištrinta, false – palikta (albumai ar prašymai), null – jau nebetinka (patvirtinta, atsirado įrenginys)
     */
    private function remove(string $id, Carbon $before, Carbon $maxAge): ?bool
    {
        return DB::transaction(function () use ($id, $before, $maxAge): ?bool {
            $account = Account::query()->lockForUpdate()->find($id);

            if ($account === null || $account->created_at >= $before || ! $account->awaitsVerification()) {
                return null;
            }

            // Žmogus ką tik vėl paprašė nuorodos (RegisterController siunčia ją esamai paskyrai): nešalinam po jo kojomis,
            // kol paskyra nėra senesnė nei unverified_max_days (D-415).
            if ($account->created_at >= $maxAge
                && LoginToken::query()->where('account_id', $account->id)->where('created_at', '>=', Carbon::now()->subDay())->exists()) {
                return null;
            }

            if ($account->albums()->exists() || $account->emailChangeRequests()->exists()) {
                return false;
            }

            LoginToken::query()->where('account_id', $account->id)->delete();
            $account->delete();

            return true;
        });
    }
}
