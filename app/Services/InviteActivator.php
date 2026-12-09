<?php

namespace App\Services;

use App\Enums\InviteStatus;
use App\Exceptions\InviteNotUsable;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\Invite;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kur pakvietimas virsta įrenginio sesija.
 */
final class InviteActivator
{
    /**
     * Aktyvuoja pakvietimą šiam įrenginiui ir grąžina įrenginio žetoną slapukui.
     *
     * @throws InviteNotUsable
     */
    public function activate(Invite $invite, ?string $userAgent): string
    {
        return DB::transaction(function () use ($invite, $userAgent): string {
            // Eilutė užrakinama, kad du vienalaikiai paspaudimai neužimtų tos pačios vietos.
            $locked = Invite::query()->lockForUpdate()->findOrFail($invite->id);

            $status = $locked->status();

            if ($status !== InviteStatus::Active) {
                throw new InviteNotUsable($status);
            }

            $account = $locked->account;

            if ($account === null) {
                $account = Account::query()->create(['plan' => $locked->plan]);
                $locked->account()->associate($account);
                $locked->save();
            }

            // Tarifo pabaiga iš pakvietimo pereina į paskyrą (D-328); jau turimos nekeičiame.
            // Tik pirmai aktyvacijai: vėliau operatorius galėjo pašalinti pabaigą (LIM3), ir kitas įrenginys jos negrąžina.
            if ($locked->plan_until !== null && $account->plan_until === null && $locked->devicesInUse() === 0) {
                $account->plan_until = $locked->plan_until;
                $account->save();
            }

            return DeviceSession::open($account, $locked, $userAgent);
        });
    }
}
