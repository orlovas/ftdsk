<?php

namespace App\Jobs;

use App\Enums\Plan;
use App\Mail\PlanEnding;
use App\Models\Account;
use App\Models\Album;
use App\Support\Limits;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;

/**
 * Laiškas prieš ftdsk+ pabaigą (D-327, D-456). Eilėje – tik paskyros id ir dienos: adresas ir data skaitomi jau užduotyje,
 * todėl jų nėra jobs ir failed_jobs. Prieš pabaigą (days > 0): jei paskyra nebe Plus, tarifas pratęstas ar adreso nebėra –
 * laiško nėra. Pabaigos dieną (days = 0): tik jei paskyra vis dar Free (per tą laiką nesusimokėjo).
 * Kai pirkimas įjungtas (D-464), laiškas veda į /app/billing; kitaip – kontaktinis el. paštas.
 */
final class SendPlanNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $accountId, public readonly int $days)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(): void
    {
        $account = Account::query()->find($this->accountId);

        if ($account === null || $account->email === null || $account->plan_until === null) {
            return;
        }

        $ended = $this->days === 0;
        if ($ended ? $account->plan !== Plan::Free : ($account->plan !== Plan::Plus || $account->plan_until->isPast())) {
            return;
        }

        $free = Limits::forPlan(Plan::Free);
        $contact = config('ftdsk.landing.contact_email');

        // Mail::to($account): laiškas eina paskyros kalba (Account::preferredLocale, LOC1).
        Mail::to($account)->send(new PlanEnding(
            $this->days,
            // UTC data: tarifas baigiasi UTC dienos pabaigoje (D-328), kaip ir laiškų langai bei ftdsk:expire-plans.
            $account->plan_until->copy()->utc()->format('Y-m-d'),
            Number::fileSize((int) $free->quotaShownBytes()),
            intdiv($free->maxFileBytes(), 1024 * 1024),
            is_string($contact) && $contact !== '' ? $contact : null,
            Album::titlesWithRaw($account->id),
            (int) config('ftdsk.raw.erase_after_days'),
            config('ftdsk.billing.enabled') ? route('app.billing') : null,
        ));
    }
}
