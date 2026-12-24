<?php

namespace App\Jobs;

use App\Enums\Plan;
use App\Mail\BillingNotice;
use App\Models\Account;
use App\Services\Billing\Renewal;
use App\Support\Euro;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Laiškas apie mokėjimą (D-292, D-485): payment_failed – pirmas nesėkmingas pratęsimas, renewal – priminimas prieš metinį
 * pratęsimą. Kaip SendPlanNotice: eilėje – tik paskyros id ir rūšis, adresas ir data skaitomi užduotyje. Jei tuo metu
 * paskyra nebe Plus, tarifas pasibaigęs, adreso nėra ar (renewal) metinis pratęsimas atšauktas arba keičiamas mėnesiniu – laiško nėra.
 */
final class SendBillingNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $accountId, public readonly string $kind)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(Renewal $renewal): void
    {
        $account = Account::query()->find($this->accountId);

        if ($account === null || $account->email === null || $account->plan !== Plan::Plus || $account->plan_until === null || $account->plan_until->isPast()) {
            return;
        }

        if ($this->kind === 'renewal' && ! $renewal->yearly($account)) {
            return;
        }

        $amount = '';

        if ($this->kind === 'renewal') {
            $cents = $renewal->yearlyAmountCents($account);

            if ($cents === null) {
                return;
            }

            $amount = Euro::format($cents, $account->preferredLocale() ?? Locales::default());
        }

        // UTC data (D-486): tarifas baigiasi UTC dienos pabaigoje, kaip ir kituose laiškuose.
        Mail::to($account)->send(new BillingNotice($this->kind, $account->plan_until->copy()->utc()->format('Y-m-d'), $amount));
    }
}
