<?php

namespace App\Jobs;

use App\Mail\WithdrawalReceived;
use App\Models\Account;
use App\Services\ActionLog;
use App\Support\DisplayTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use LogicException;

/**
 * Patvirtinimas, kad atsisakymo pareiškimas gautas (D-503). Eilėje – tik id: pateikimo laikas
 * imamas iš žurnalo, todėl pakartota užduotis kito laiko neparašys.
 */
final class SendWithdrawalReceipt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $accountId, public readonly string $subscriptionId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(ActionLog $log): void
    {
        $account = Account::query()->find($this->accountId);

        if ($account === null || $account->email === null) {
            return;
        }

        $submittedAt = $log->withdrawalReceivedAt($account, $this->subscriptionId)
            ?? throw new LogicException('A withdrawal receipt needs a logged statement.');

        // Mail::to($account): laiškas eina paskyros kalba (Account::preferredLocale).
        Mail::to($account)->send(new WithdrawalReceived(
            $account->slug === null ? $account->email : $account->email.' ('.$account->slug.')',
            $this->subscriptionId,
            DisplayTime::exact($submittedAt),
            (string) config('ftdsk.landing.contact_email'),
        ));
    }
}
