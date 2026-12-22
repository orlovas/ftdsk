<?php

namespace App\Jobs;

use App\Mail\ExportReady;
use App\Models\AccountExport;
use App\Support\DisplayTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Laiškas fotografui, kad visų albumų eksportas paruoštas (D-450). Eilėje – tik eksporto id. Laiške – nuoroda į kabinetą, ne
 * į failus: laišką persiuntus, failų kitas negaus.
 */
final class SendExportReady implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(): void
    {
        $export = AccountExport::query()->with('account')->find($this->exportId);

        if ($export === null || $export->expires_at === null || $export->expires_at->isPast() || $export->account->email === null) {
            return;
        }

        // Mail::to($account): laiškas eina paskyros kalba (Account::preferredLocale).
        Mail::to($export->account)->send(new ExportReady(route('app.export'), (string) DisplayTime::format($export->expires_at)));
    }
}
