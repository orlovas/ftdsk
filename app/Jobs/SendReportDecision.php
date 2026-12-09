<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Mail\ReportDecided;
use App\Models\ContentReport;
use Illuminate\Mail\Mailable;

/**
 * Sprendimas pranešėjui (10-LEGAL-PACKAGE 6.5, šablonas B). Eilėje – tik pranešimo id. Siunčiama tik apie priimtą sprendimą
 * ir tik jei pranešėjas nurodė el. paštą.
 */
final class SendReportDecision extends ReportMailJob
{
    protected function mailable(ContentReport $report): ?Mailable
    {
        if ($report->status === ReportStatus::New) {
            return null;
        }

        return new ReportDecided($report->url, $report->status, (string) $report->decision_note);
    }
}
