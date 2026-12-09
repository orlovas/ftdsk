<?php

namespace App\Jobs;

use App\Mail\ReportReceived;
use App\Models\ContentReport;
use Illuminate\Mail\Mailable;

/**
 * Patvirtinimas pranešėjui, kad pranešimas gautas (10-LEGAL-PACKAGE 6.5, šablonas A). Eilėje – tik pranešimo id.
 * Pranešimas be el. pašto (csam) arba jau ištrintas – nieko nesiunčiama.
 */
final class SendReportReceipt extends ReportMailJob
{
    protected function mailable(ContentReport $report): Mailable
    {
        return new ReportReceived($report->url, $report->created_at);
    }
}
