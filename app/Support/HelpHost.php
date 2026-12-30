<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pagalbos serveris (FTDSK_HELP_HOST, help.ftdsk.com). Čia – vienintelė vieta, kuri sprendžia, ar užklausa atėjo į jį ir ką
 * jame galima: tik GET ir HEAD į šiam domenui priskirtus maršrutus (routes/help.php). Visa kita – 404, todėl naujas maršrutas
 * šiame serveryje uždarytas, kol neįrašytas į routes/help.php. Išjungus FTDSK_HELP_ENABLED, atsako tik /up.
 */
final class HelpHost
{
    /**
     * Serverio vardas mažosiomis raidėmis arba '', kai jis nenurodytas. Iš reikšmės su schema ar prievadu imamas tik vardas:
     * kitaip vartai serverio neatpažintų ir jame atsivertų visa programa. Sutampantis su programos ar galerijų domenu
     * nepaisomas: kitaip per vieną klaidą .env faile užsidarytų visa svetainė.
     */
    public static function name(): string
    {
        $value = config('ftdsk.help.host');
        $value = is_string($value) ? strtolower(trim($value)) : '';
        $host = rtrim((string) parse_url(str_contains($value, '://') ? $value : '//'.$value, PHP_URL_HOST), '.');

        return in_array($host, [Subdomains::mainHost(), Subdomains::root()], true) ? '' : $host;
    }

    public static function enabled(): bool
    {
        return self::name() !== '' && (bool) config('ftdsk.help.enabled');
    }

    /** Taškas vardo gale – tas pats serveris. */
    public static function is(Request $request): bool
    {
        return self::name() !== '' && rtrim(strtolower($request->getHost()), '.') === self::name();
    }

    /** Adresas pagalbos serveryje: iš konfigūracijos, ne iš Host antraštės. */
    public static function url(string $path = ''): string
    {
        return Subdomains::address(self::name(), $path);
    }

    /**
     * Kviečiama iš HelpHostGate prieš maršrutizaciją: taip kiti metodai ir naršyklės preflight negauna nei 405, nei CORS
     * atsakymo.
     */
    public static function guard(Request $request): void
    {
        abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);

        try {
            $route = Route::getRoutes()->match($request);
        } catch (HttpException) {
            abort(404); // tokio adreso nėra arba jis priima tik kitus metodus
        }

        abort_unless($route->getDomain() === self::name() && (self::enabled() || $request->is('up')), 404);
    }
}
