<?php

namespace App\Services;

use App\Enums\InviteStatus;
use App\Exceptions\InviteNotUsable;
use App\Models\Account;
use App\Models\Invite;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;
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

            $token = SecretToken::generate();

            $locked->deviceSessions()->create([
                'account_id' => $account->id,
                'token_hash' => SecretToken::hash($token),
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
                'last_seen_at' => Carbon::now(),
            ]);

            return $token;
        });
    }
}
