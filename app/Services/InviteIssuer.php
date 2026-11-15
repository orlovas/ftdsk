<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\Invite;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;

final class InviteIssuer
{
    /**
     * Sukuria pakvietimą. Žetonas grąžinamas vieną kartą ir niekur nesaugomas.
     *
     * @return array{invite: Invite, token: string}
     */
    public function issue(Plan $plan, ?int $validDays = null): array
    {
        $token = SecretToken::generate();

        $invite = Invite::query()->create([
            'token_hash' => SecretToken::hash($token),
            'plan' => $plan,
            'max_devices' => (int) config('ftdsk.invite.max_devices'),
            'expires_at' => Carbon::now()->addDays($validDays ?? (int) config('ftdsk.invite.valid_days')),
        ]);

        return ['invite' => $invite, 'token' => $token];
    }
}
