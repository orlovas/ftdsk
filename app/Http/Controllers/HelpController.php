<?php

namespace App\Http\Controllers;

use App\Http\GuestLocale;
use App\Support\HelpHost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pagalbos puslapiai (help.ftdsk.com) ir nuoroda į juos iš pagrindinio domeno. Kol kas – tik ruošinys su antrašte.
 */
final class HelpController extends Controller
{
    /** „/“ pagalbos serveryje: į puslapį naršyklės kalba. Slapukų čia nėra, todėl sprendžia tik Accept-Language. */
    public function root(Request $request): RedirectResponse
    {
        $header = $request->header('Accept-Language');
        $locale = GuestLocale::fromAcceptLanguage(is_string($header) ? $header : null);

        return redirect()->away(HelpHost::url($locale))->setVary('Accept-Language');
    }

    public function home(): View
    {
        return view('help.home');
    }

    /** Gyvybės patikra pagalbos serveryje; veikia ir išjungus pagalbą. */
    public function up(): Response
    {
        return response('OK');
    }

    /** ftdsk.com/pagalba ir /help. */
    public function link(): RedirectResponse
    {
        abort_unless(HelpHost::enabled(), 404);

        return redirect()->away(HelpHost::url());
    }
}
