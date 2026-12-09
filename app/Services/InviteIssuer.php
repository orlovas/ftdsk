<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Invite;
use App\Rules\PhotographerSlug;
use App\Support\SecretToken;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class InviteIssuer
{
    /**
     * Sukuria pakvietimą. Žetonas grąžinamas vieną kartą ir niekur nesaugomas.
     * Su adreso dalimi (slug) paskyra sukuriama iš karto, o InviteActivator ją tik prijungia: taip adresas
     * rezervuojamas ir nereikia atskiros pakvietimo kolonos. Galiojimui pasibaigus, adresas lieka užimtas.
     *
     * @return array{invite: Invite, token: string}
     *
     * Plus pakvietimas gauna tarifo pabaigą: nurodytą arba ftdsk.plan.default_until (D-328); ji aktyvavus pereina į paskyrą.
     *
     * @throws ValidationException jei adreso dalis netinka arba jau užimta
     */
    public function issue(Plan $plan, ?int $validDays = null, ?string $slug = null, ?CarbonInterface $planUntil = null): array
    {
        if ($slug !== null) {
            Validator::make(
                ['slug' => $slug],
                ['slug' => [new PhotographerSlug, 'unique:accounts,slug']],
                ['slug.unique' => __('ftdsk.slug.taken')],
            )->validate();
        }

        $token = SecretToken::generate();

        $invite = DB::transaction(function () use ($plan, $validDays, $slug, $token, $planUntil): Invite {
            $invite = Invite::query()->create([
                'token_hash' => SecretToken::hash($token),
                'plan' => $plan,
                'max_devices' => (int) config('ftdsk.invite.max_devices'),
                'plan_until' => $plan === Plan::Plus ? ($planUntil ?? Carbon::parse((string) config('ftdsk.plan.default_until'))->endOfDay()) : $planUntil,
                'expires_at' => Carbon::now()->addDays($validDays ?? (int) config('ftdsk.invite.valid_days')),
            ]);

            if ($slug !== null) {
                $account = new Account(['plan' => $plan]);
                $account->slug = $slug;
                $account->save();

                $invite->account()->associate($account)->save();
            }

            return $invite;
        });

        return ['invite' => $invite, 'token' => $token];
    }
}
