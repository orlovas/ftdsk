<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use App\Support\Referral;
use Illuminate\Http\RedirectResponse;

/**
 * /r/{vardas}: rekomendacijos nuoroda veda į pradinį puslapį (kol jis išjungtas – į registraciją) su „ref“ adrese.
 * Duomenų bazės neklausia, todėl atsakymas neišduoda, ar toks fotografas yra. Adresas – iš konfigūracijos.
 */
final class ReferralController extends Controller
{
    public function __invoke(string $photographer): RedirectResponse
    {
        $code = Referral::code($photographer);
        $page = config('ftdsk.landing.enabled') ? Locales::homeRoute(Locales::default()) : 'register';
        $path = route($page, $code === null ? [] : ['ref' => $code], false);

        return redirect()->away(rtrim((string) config('app.url'), '/').$path, 302);
    }
}
