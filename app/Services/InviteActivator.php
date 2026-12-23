<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\InviteStatus;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Exceptions\InviteNotUsable;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\Invite;
use App\Support\AccountEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vienintelė vieta, kur pakvietimas virsta įrenginio sesija.
 */
final class InviteActivator
{
    public function __construct(private readonly ActionLog $log) {}

    /**
     * Aktyvuoja pakvietimą šiam įrenginiui ir grąžina įrenginio žetoną slapukui.
     *
     * @param  mixed  $email  ką įrašė žmogus; skaitomas tik tada, kai Invite::needsEmail()
     *
     * @throws InviteNotUsable
     * @throws ValidationException kai reikia el. pašto, o jis netinka arba užimtas; tada niekas neįrašoma
     */
    public function activate(Invite $invite, ?string $userAgent, mixed $email = null): string
    {
        return DB::transaction(function () use ($invite, $userAgent, $email): string {
            // Paskyros eilutė pirma: riba imama iš paskyros, ir ji negali pasikeisti tarp patikros ir įrenginio.
            // account_id skaitomas iš naujo: perduotas pakvietimas galėjo būti nuskaitytas, kol paskyros dar nebuvo,
            // o tada eiliškumas (paskyra, paskui pakvietimas) sulūžtų ir vienalaikės aktyvacijos galėtų užstrigti.
            $accountId = Invite::query()->whereKey($invite->id)->value('account_id');

            if ($accountId !== null) {
                Account::query()->lockForUpdate()->find($accountId);
            }

            // Eilutė užrakinama, kad du vienalaikiai paspaudimai neužimtų tos pačios vietos.
            $locked = Invite::query()->lockForUpdate()->findOrFail($invite->id);

            $status = $locked->status();

            if ($status !== InviteStatus::Active) {
                throw new InviteNotUsable($status);
            }

            $account = $locked->account;
            $needsEmail = $locked->needsEmail();

            if ($account === null) {
                $account = Account::query()->create(['plan' => $locked->plan]);
                $locked->account()->associate($account);
                $locked->save();
            }

            if ($needsEmail) {
                // Nepatvirtintas, kaip ir įrašytas kabinete (D-073): patvirtins pirmas prisijungimas nuoroda iš laiško.
                $account->email = AccountEmail::validate($email);

                try {
                    $account->save();
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['email' => __('ftdsk.email.taken')]);
                }
            }

            // Tarifo pabaiga iš pakvietimo pereina į paskyrą (D-328); jau turimos nekeičiame.
            // Tik pirmai aktyvacijai: vėliau operatorius galėjo pakeisti pabaigą (LIM3), ir kitas įrenginys jos negrąžina.
            if ($locked->plan_until !== null && $account->plan_until === null && $locked->deviceSessions()->whereNull('revoked_at')->doesntExist()) {
                $account->plan_until = $locked->plan_until;
                $account->save();
            }

            // Kainos garantija (D-269, D-481): kas aktyvuoja pakvietimą su ftdsk+, kainą išlaiko; ankstesnės datos nekeičiame.
            if ($locked->plan === Plan::Plus && $account->price_locked_until === null) {
                $account->price_locked_until = Carbon::parse((string) config('ftdsk.billing.price_locked_until'))->startOfDay();
                $account->save();
            }

            // Mygtukas „Pradėti“ yra sutikimas su sąlygomis (tai parašyta virš jo): įrašomas kiekvienas paspaudimas,
            // nes sąlygos keičiasi, o iš įrašo laiko matyti, su kuriomis sutikta.
            $this->log->record(ActorType::System, null, LoggedAction::TermsAccepted, $account, [], null);

            return DeviceSession::open($account, $locked, $userAgent);
        });
    }
}
