<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;
use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Jobs\SendWithdrawalReceipt;
use App\Models\Account;
use App\Services\ActionLog;
use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Gautas atsisakymo per 14 dienų pareiškimas (D-503): eilutė žurnale, kurios created_at – pateikimo laikas, ir laiškas pirkėjui.
 * Sava transakcija prieš Stripe veiksmus: jiems nepavykus, pareiškimas vis tiek pateiktas. Vienai prenumeratai – viena
 * eilutė ir vienas laiškas, kad ir kiek kartų spausta.
 */
final class WithdrawalStatement
{
    public function __construct(private readonly ActionLog $log, private readonly AlertSender $alerts) {}

    public function receive(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            // Paskyros užraktas: du vienalaikiai paspaudimai neturi parašyti dviejų laikų.
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);
            $subscriptionId = (string) $locked->stripe_subscription_id;

            // Tuščia – tuo metu kitas paspaudimas atsisakymą jau baigė: jo pareiškimas įrašytas.
            if ($subscriptionId === '' || $this->log->withdrawalReceivedAt($locked, $subscriptionId) !== null) {
                return;
            }

            $this->log->record(ActorType::System, null, LoggedAction::WithdrawalReceived, $locked, ['subscription' => $subscriptionId], null);

            // Toje pačioje transakcijoje (eilė – duomenų bazėje): pareiškimo be laiško nebūna.
            SendWithdrawalReceipt::dispatch($locked->id, $subscriptionId);
        });
    }

    /**
     * Kada pateiktas dabartinės prenumeratos pareiškimas, jei jis dar neįvykdytas; null – nepateiktas arba jau įvykdytas.
     * Įvykdytas – kai prenumeratos nebėra arba ji baigta po pateikimo: ankstesnis paprastas atšaukimas pinigų negrąžina.
     */
    public function unfinishedSince(Account $account): ?Carbon
    {
        if ($account->stripe_subscription_id === null) {
            return null;
        }

        $since = $this->log->withdrawalReceivedAt($account, $account->stripe_subscription_id);
        $ended = $account->subscription_cancel_at;

        return $since !== null && $ended?->isFuture() === false && $ended->greaterThanOrEqualTo($since) ? null : $since;
    }

    /**
     * Operatoriui – ne dažniau kaip kartą per parą vienai prenumeratai. Dvigubas paspaudimas, kai pirmasis viską užbaigė, tyli.
     * Žinutėje tik id; ką daryti – docs/billing.md.
     */
    public function alertIfUnfinished(Account $account): void
    {
        $fresh = Account::query()->findOrFail($account->id);
        $since = $this->unfinishedSince($fresh);
        $key = 'withdrawal-unfinished:'.$fresh->stripe_subscription_id;

        if ($since === null || ! Cache::add($key, true, 86400)) {
            return;
        }

        $sent = $this->alerts->send(
            'ftdsk: 14-day withdrawal of account '.$fresh->id.' ('.$fresh->stripe_subscription_id.'), submitted '.DisplayTime::exact($since).', is not finished. What to do: docs/billing.md, "Незавершённый отказ".',
            'Unfinished withdrawal alert not delivered.',
            ['account' => $fresh->id],
        );

        if (! $sent) {
            // Neišsiųsta žinutė neturi užčiaupti kitos visai parai.
            Cache::forget($key);
        }
    }
}
