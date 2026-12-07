<?php

namespace App\Http\Controllers;

use App\Alerts\ContentReportAlerts;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Jobs\SendReportReceipt;
use App\Models\Account;
use App\Models\ContentReport;
use App\Reports\ReportTarget;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

use function Illuminate\Support\defer;

/**
 * Viešas pranešimas apie neteisėtą turinį ftd.sk/pranesti (DSA 16 str., D-273). Laukai – 10-LEGAL-PACKAGE 6.2.
 *
 * Šlamštas be išorinių paslaugų: užklausų riba vienam tinklui (throttle:reports, AppServiceProvider), paslėptas laukas ir
 * mažiausias pildymo laikas (reports.min_fill_seconds). Šlamštu palaikytas pateikimas gauna tą patį atsakymą kaip tikras,
 * bet niekur neįrašomas – robotas nemato, kas jį išdavė. IP nesaugomas (D-304).
 */
final class ReportController extends Controller
{
    /** Paslėpto lauko vardas: žmogus jo nemato ir nepildo. */
    private const HONEYPOT = 'homepage';

    public function create(Request $request): View
    {
        return view('report.create', [
            'categories' => ReportCategory::cases(),
            // Pildymo pradžia – užšifruota: robotas negali jos pasukti atgal.
            'started' => Crypt::encryptString((string) Carbon::now()->getTimestamp()),
            'honeypot' => self::HONEYPOT,
            // Galerijos poraštė perduoda savo adresą; formoje jį galima pakeisti.
            'url' => is_string($request->query('url')) ? mb_substr($request->query('url'), 0, 2048) : '',
            'explanationMax' => (int) config('ftdsk.reports.explanation_max_length'),
            'sent' => (bool) $request->session()->get('report_sent'),
            'contact' => (string) config('ftdsk.landing.contact_email'),
        ]);
    }

    public function store(Request $request, ContentReportAlerts $alerts): RedirectResponse
    {
        $request->merge(['reporter_email' => Account::normalizeEmail($request->input('reporter_email')) ?: null]);

        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'category' => ['required', Rule::enum(ReportCategory::class)],
            'explanation' => ['required', 'string', 'max:'.(int) config('ftdsk.reports.explanation_max_length')],
            'reporter_name' => ['nullable', 'string', 'max:200'],
            'reporter_email' => [
                Rule::requiredIf(fn (): bool => ReportCategory::tryFrom((string) $request->input('category'))?->needsContact() ?? true),
                'nullable', 'email:rfc', 'max:254',
            ],
            'good_faith' => ['accepted'],
        ], [
            'url.*' => __('ftdsk.report.error.url'),
            'category.*' => __('ftdsk.report.error.category'),
            'explanation.required' => __('ftdsk.report.error.explanation'),
            'explanation.max' => __('ftdsk.report.error.explanation_max', ['max' => (int) config('ftdsk.reports.explanation_max_length')]),
            'reporter_name.*' => __('ftdsk.report.error.name'),
            'reporter_email.*' => __('ftdsk.report.error.email'),
            'good_faith.*' => __('ftdsk.report.error.good_faith'),
        ]);

        if (! $this->looksHuman($request)) {
            return $this->sent();
        }

        $url = ReportTarget::normalize($validated['url']);
        $category = ReportCategory::from($validated['category']);

        $report = DB::transaction(function () use ($validated, $url, $category): ContentReport {
            $report = ContentReport::query()->create([
                'url' => mb_substr($url, 0, 2048),
                ...ReportTarget::resolve($url),
                'category' => $category,
                'explanation' => $validated['explanation'],
                'reporter_name' => ($validated['reporter_name'] ?? null) ?: null,
                'reporter_email' => $validated['reporter_email'] ?? null,
                'good_faith_at' => Carbon::now(),
                'status' => ReportStatus::New,
            ]);

            // Eilėje – tik pranešimo id: adresas imamas užduotyje, kad nepatektų į jobs ir failed_jobs.
            if ($report->reporter_email !== null) {
                SendReportReceipt::dispatch($report->id)->afterCommit();
            }

            return $report;
        });

        // Telegram laukiamas iki 10 s: atsakymas pranešėjui jo nelaukia. Neišsiųstas perspėjimas pranešimo neatšaukia.
        defer(fn () => $alerts->received($report));

        return $this->sent();
    }

    private function looksHuman(Request $request): bool
    {
        if ((string) $request->input(self::HONEYPOT, '') !== '') {
            return false;
        }

        try {
            $started = (int) Crypt::decryptString((string) $request->input('started'));
        } catch (DecryptException) {
            return false;
        }

        return Carbon::now()->getTimestamp() - $started >= (int) config('ftdsk.reports.min_fill_seconds');
    }

    private function sent(): RedirectResponse
    {
        return redirect()->route('report')->with('report_sent', true);
    }
}
