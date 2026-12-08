<?php

namespace App\Jobs;

use App\Mail\ReportReceived;
use App\Models\ContentReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Patvirtinimas pranešėjui, kad pranešimas gautas (10-LEGAL-PACKAGE 6.5, šablonas A). Eilėje – tik pranešimo id.
 * Pranešimas be el. pašto (csam) arba jau ištrintas – nieko nesiunčiama.
 */
final class SendReportReceipt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $reportId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(): void
    {
        $report = ContentReport::query()->find($this->reportId);

        if ($report === null || $report->reporter_email === null) {
            return;
        }

        Mail::to($report->reporter_email)->send(new ReportReceived($report->url, $report->created_at));
    }
}
