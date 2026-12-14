<?php

namespace App\Jobs;

use App\Alerts\RawNoticeAlerts;
use App\Enums\Plan;
use App\Mail\RawErasing;
use App\Models\Account;
use App\Models\Album;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Laiškas prieš ištrinant RAW po ftdsk+ (D-354, Q-103). Kaip SendPlanNotice: eilėje – tik paskyros id ir dienos. Jei per
 * tą laiką paskyra grįžo į ftdsk+, RAW nebėra ar adreso nėra – laiško nėra.
 */
final class SendRawEraseNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $accountId, public readonly int $days)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    /** Visi bandymai nepavyko: be šito apie neišėjusį laišką liktų tik eilutė failed_jobs. */
    public function failed(): void
    {
        app(RawNoticeAlerts::class)->failed($this->accountId, $this->days);
    }

    public function handle(): void
    {
        $account = Account::query()->find($this->accountId);

        if ($account === null || $account->email === null || $account->plan !== Plan::Free
            || $account->raw_erase_after === null || $account->raw_erase_after->isPast()) {
            return;
        }

        $albums = Album::titlesWithRaw($account->id);

        if ($albums === []) {
            return;
        }

        $contact = config('ftdsk.landing.contact_email');

        Mail::to($account)->send(new RawErasing(
            $this->days,
            $account->raw_erase_after->copy()->utc()->format('Y-m-d'),
            $albums,
            is_string($contact) && $contact !== '' ? $contact : null,
        ));
    }
}
