<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\InviteStatus;
use App\Enums\LoggedAction;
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
    public function __construct(private readonly ActionLog $log) {}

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
            // Tik pirmai aktyvacijai: vėliau operatorius galėjo pakeisti pabaigą (LIM3), ir kitas įrenginys jos negrąžina.
            if ($locked->plan_until !== null && $account->plan_until === null && $locked->devicesInUse() === 0) {
                $account->plan_until = $locked->plan_until;
                $account->save();
            }

            // Mygtukas „Pradėti“ yra sutikimas su sąlygomis (tai parašyta virš jo): įrašomas kiekvienas paspaudimas,
            // nes sąlygos keičiasi, o iš įrašo laiko matyti, su kuriomis sutikta.
            $this->log->record(ActorType::System, null, LoggedAction::TermsAccepted, $account, [], null);

            return DeviceSession::open($account, $locked, $userAgent);
        });
    }
}
