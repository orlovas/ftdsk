<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Mail\ReportDecided;
use App\Models\ContentReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Sprendimas pranešėjui (10-LEGAL-PACKAGE 6.5, šablonas B). Eilėje – tik pranešimo id. Siunčiama tik apie priimtą sprendimą
 * ir tik jei pranešėjas nurodė el. paštą.
 */
final class SendReportDecision implements ShouldQueue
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

        if ($report === null || $report->reporter_email === null || $report->status === ReportStatus::New) {
            return;
        }

        Mail::to($report->reporter_email)->send(new ReportDecided($report->url, $report->status, (string) $report->decision_note));
    }
}
