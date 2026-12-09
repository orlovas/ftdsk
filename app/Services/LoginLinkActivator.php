<?php

namespace App\Services;

use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\LoginToken;
use App\Support\Limits;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kur nuoroda iš laiško virsta įrenginio sesija.
 */
final class LoginLinkActivator
{
    /**
     * Prijungia įrenginį prie nuorodos paskyros ir grąžina žetoną slapukui; null – nuoroda nebetinka.
     */
    public function activate(LoginToken $link, ?string $userAgent): ?string
    {
        return DB::transaction(function () use ($link, $userAgent): ?string {
            // Pirma paskyra, paskui nuoroda – visada ta pačia tvarka: du vienalaikiai prisijungimai skirtingomis tos
            // pačios paskyros nuorodomis eina vienas po kito ir neviršija įrenginių ribos, o ne užsirakina tarpusavyje.
            $account = Account::query()->lockForUpdate()->findOrFail($link->account_id);
            $locked = LoginToken::query()->lockForUpdate()->findOrFail($link->id);

            if (! $locked->isUsable()) {
                return null;
            }

            // Nuoroda iš laiško įrodo, kad adresas – paties žmogaus (G2): pirmą kartą atidarius – el. paštas patvirtintas.
            if ($account->email_verified_at === null) {
                $account->email_verified_at = Carbon::now();
                $account->save();
            }

            // Panaudota ši nuoroda ir kartu visos ankstesnės: laiškai pašto dėžutėje nebetinka.
            LoginToken::query()
                ->where('account_id', $account->id)
                ->whereNull('used_at')
                ->update(['used_at' => Carbon::now()]);

            foreach ($this->devicesToReplace($account) as $device) {
                $device->revoke();
            }

            return DeviceSession::open($account, null, $userAgent);
        });
    }

    /**
     * Kurie įrenginiai bus atjungti, kad tilptų naujas (D-072): seniausiai matyti. Atsisakyti negalima,
     * nes nuoroda iš laiško – ir būdas atgauti paskyrą praradus visus įrenginius.
     *
     * @return Collection<int, DeviceSession>
     */
    public function devicesToReplace(Account $account): Collection
    {
        $active = $account->deviceSessions()->whereNull('revoked_at');
        $excess = (clone $active)->count() - Limits::for($account)->maxDevices() + 1;

        if ($excess <= 0) {
            return new Collection;
        }

        return $active->orderBy('last_seen_at')->orderBy('id')->limit($excess)->get();
    }
}
