<?php

namespace App\Jobs;

use App\Models\ContentReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Bendra pranešimo apie turinį laiškų užduotis: eilėje keliauja tik pranešimo id, laiškas siunčiamas tik jei yra el. paštas.
 */
abstract class ReportMailJob implements ShouldQueue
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

        $mail = $this->mailable($report);

        if ($mail === null) {
            return;
        }

        Mail::to($report->reporter_email)->send($mail);
    }

    abstract protected function mailable(ContentReport $report): ?Mailable;
}
