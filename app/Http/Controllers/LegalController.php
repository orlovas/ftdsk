<?php

namespace App\Http\Controllers;

use App\Http\DeviceCookie;
use App\Support\Locales;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;

/**
 * Teisiniai puslapiai: /salygos (paslaugų teikimo sąlygos), /salygos/duomenu-tvarkymas (DPA), /privatumas,
 * /subtvarkytojai. Tekstai – Drive `24-LEGAL-PROD.md` (PRODUCTION, Sergej 2026-12-21), kalbos failai `lang/{lt,en}/legal.php`.
 *
 * Kintamieji tekstuose: :company, :code, :address – ftdsk.landing.company_* (tik iš aplinkos), :date – sąlygų redakcija
 * ftdsk.billing.terms_version (D-498). Ta pati reikšmė įrašoma pirkėjui (billing_profiles.terms_version), todėl puslapis
 * ir sutikimas visada rodo vieną redakciją.
 */
final class LegalController extends Controller
{
    public function terms(Request $request): View
    {
        return $this->document($request, 'tos');
    }

    public function dpa(Request $request): View
    {
        return $this->document($request, 'dpa');
    }

    public function privacy(Request $request): View
    {
        return $this->document($request, 'privacy');
    }

    public function subprocessors(Request $request): View
    {
        return $this->document($request, 'subprocessors');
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

    /** Redakcija dar juodraštis: puslapis rodo „juodraštis“. Pirkimo uždarymas tokiu atveju – D-498, atskiras PR. */
    public static function isDraft(): bool
    {
        return str_starts_with((string) config('ftdsk.billing.terms_version'), 'draft');
    }

    private function document(Request $request, string $document): View
    {
        $device = DeviceCookie::device($request);

        // Prisijungęs fotografas sutinka su sąlygomis kabineto kalba, todėl ir skaito jas ta pačia, o ne naršyklės. Ankstesnę
        // kalbą po atsakymo grąžina SetLocale, kurio viduje šis valdiklis veikia.
        if ($device !== null) {
            Locales::activate(Locales::ofAccount($device->account) ?? Locales::default());
        }

        // Tekstai ir šablonas ateina kartu (PR legal-pages); trūkstant bet kurio – 404, ne 500.
        abort_unless(Lang::has('legal.'.$document) && view()->exists('legal.'.$document), 404);

        return view('legal.'.$document, [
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

    // Tuščias LANDING_COMPANY_NAME neturi palikti „Paslaugą teikia , Lietuva“.
    private static function companyName(): string
    {
        return (string) config('ftdsk.landing.company_name') ?: 'MB Jodian';
    }
}
