<?php

namespace App\Alerts;

use App\Models\ContentReport;
use Illuminate\Support\Facades\Route;

/**
 * Perspėjimas operatoriui apie naują pranešimą apie turinį (D-271). Žinutėje tik pranešimo id, kategorija ir nuoroda į
 * administravimą (D-259): be pranešėjo el. pašto ir vardo, be paaiškinimo teksto, be pranešto adreso (jame – fotografo ir
 * galerijos vardai). Kategorija csam pažymima „URGENT“: sprendžiama tą pačią dieną (D-271).
 *
 * Nuoroda – iš APP_URL, ne iš užklausos Host (kaip LoginLinkIssuer). Kviečiama per defer(), neišsiųsta žinutė
 * pranešimo neatšaukia: jis jau įrašytas ir matomas administravime.
 */
final class ContentReportAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    public function received(ContentReport $report): void
    {
        $this->sender->send(
            ($report->category->isUrgent() ? 'ftdsk URGENT: ' : 'ftdsk: ')
                .'content report '.$report->id.', category '.$report->category->value.'. '
                .$this->adminLink($report),
            'Content report alert not delivered.',
        );
    }

    /**
     * Be ADMIN_ENABLED administravimo maršrutų nėra: tada tik id (jo pakanka ieškoti duomenų bazėje).
     */
    private function adminLink(ContentReport $report): string
    {
        return Route::has('admin.reports.show')
            ? rtrim((string) config('app.url'), '/').route('admin.reports.show', ['id' => $report->id], false)
            : '';
    }
}
