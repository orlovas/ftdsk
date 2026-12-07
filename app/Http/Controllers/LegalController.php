<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * /salygos (D-111, 20-DRAFT-beta-salygos.md). Įmonės pavadinimas ir kodas – tie patys nustatymai kaip pradinio puslapio
 * poraštėje (ftdsk.landing.company_*): kodas tik iš aplinkos, tuščias – eilutė be jo.
 */
final class LegalController extends Controller
{
    public function betaTerms(): View
    {
        $company = (string) config('ftdsk.landing.company_name');
        $code = (string) config('ftdsk.landing.company_code');

        return view('legal.beta', [
            'provider' => $code === ''
                ? __('ftdsk.beta_terms.provider', ['company' => $company])
                : __('ftdsk.beta_terms.provider_with_code', ['company' => $company, 'code' => $code]),
            'reportLink' => '<a class="link" href="'.e(route('report')).'">'.e(__('ftdsk.beta_terms.report_label')).'</a>',
        ]);
    }
}
