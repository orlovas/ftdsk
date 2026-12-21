<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Lang;

/**
 * Teisiniai puslapiai: /salygos (paslaugų teikimo sąlygos), /salygos/duomenu-tvarkymas (DPA), /privatumas,
 * /subtvarkytojai. Tekstai – Drive `24-LEGAL-PROD.md` (PRODUCTION, Sergej 2026-12-21), kalbos failai `lang/{lt,en}/legal.php`.
 *
 * Kintamieji tekstuose: :company, :code, :address – ftdsk.landing.company_* (tik iš aplinkos), :date – sąlygų redakcija
 * ftdsk.billing.terms_version (D-498). Ta pati reikšmė įrašoma pirkėjui (billing_profiles.terms_version), todėl puslapis
 * ir sutikimas visada rodo vieną redakciją.
 *
 * Kol `legal.*` tekstų dar nėra (jie ateina atskiru PR), /salygos rodo beta sąlygas, o kiti puslapiai atsako 404.
 */
final class LegalController extends Controller
{
    /** Dokumentas => šablonas resources/views/legal/{šablonas}.blade.php. */
    public const array DOCUMENTS = [
        'tos' => 'tos',
        'dpa' => 'dpa',
        'privacy' => 'privacy',
        'subprocessors' => 'subprocessors',
    ];

    public function terms(): View
    {
        return Lang::has('legal.tos') ? $this->document('tos') : $this->betaTerms();
    }

    public function dpa(): View
    {
        return $this->document('dpa');
    }

    public function privacy(): View
    {
        return $this->document('privacy');
    }

    public function subprocessors(): View
    {
        return $this->document('subprocessors');
    }

    /**
     * Kintamieji, kuriuos šablonas įstato į tekstą (tekstas escape'inamas, nuorodos – tik per šiuos raktus).
     *
     * @return array<string, string>
     */
    public static function replacements(): array
    {
        $version = (string) config('ftdsk.billing.terms_version');

        return [
            'company' => self::companyName(),
            'code' => (string) config('ftdsk.landing.company_code'),
            'address' => (string) config('ftdsk.landing.company_address'),
            'date' => $version,
        ];
    }

    /** Redakcija dar juodraštis (D-498): puslapis tai pasako, o tikras pirkimas neatidaromas. */
    public static function isDraft(): bool
    {
        return str_starts_with((string) config('ftdsk.billing.terms_version'), 'draft');
    }

    private function document(string $document): View
    {
        abort_unless(Lang::has('legal.'.$document), 404);

        return view('legal.'.self::DOCUMENTS[$document], [
            'document' => $document,
            'replacements' => self::replacements(),
            'draft' => self::isDraft(),
            'links' => [
                'report' => route('report'),
                'terms' => route('legal.terms'),
                'dpa' => route('legal.dpa'),
                'privacy' => route('legal.privacy'),
                'subprocessors' => route('legal.subprocessors'),
            ],
        ]);
    }

    private function betaTerms(): View
    {
        $company = self::companyName();
        $code = (string) config('ftdsk.landing.company_code');

        return view('legal.beta', [
            'provider' => $code === ''
                ? __('ftdsk.beta_terms.provider', ['company' => $company])
                : __('ftdsk.beta_terms.provider_with_code', ['company' => $company, 'code' => $code]),
            'reportLink' => '<a class="link" href="'.e(route('report')).'">'.e(__('ftdsk.beta_terms.report_label')).'</a>',
        ]);
    }

    // Tuščias LANDING_COMPANY_NAME neturi palikti „Paslaugą teikia , Lietuva“.
    private static function companyName(): string
    {
        return (string) config('ftdsk.landing.company_name') ?: 'MB Jodian';
    }
}
