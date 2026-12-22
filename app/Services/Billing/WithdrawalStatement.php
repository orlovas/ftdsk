<?php

namespace App\Services\Billing;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Jobs\SendWithdrawalReceipt;
use App\Models\Account;
use App\Services\ActionLog;
use Illuminate\Support\Facades\DB;

/**
 * Gautas atsisakymo per 14 dienų pareiškimas (D-503): eilutė žurnale, kurios created_at – pateikimo laikas, ir laiškas pirkėjui.
 * Sava transakcija prieš Stripe veiksmus: jiems nepavykus, pareiškimas vis tiek pateiktas. Vienai prenumeratai – viena
 * eilutė ir vienas laiškas, kad ir kiek kartų spausta.
 */
final class WithdrawalStatement
{
    public function __construct(private readonly ActionLog $log) {}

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
}
