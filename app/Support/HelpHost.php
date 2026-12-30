<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Pagalbos serveris (FTDSK_HELP_HOST, help.ftdsk.com). Čia – vienintelė vieta, kuri sprendžia, ar užklausa atėjo į jį ir ką
 * jame galima: tik šiam domenui priskirtus maršrutus (routes/help.php) ir /up. Visa kita – 404, todėl naujas maršrutas
 * šiame serveryje uždarytas, kol neįrašytas į routes/help.php. Išjungus FTDSK_HELP_ENABLED, atsako tik /up.
 */
final class HelpHost
{
    /**
     * Serveris mažosiomis raidėmis arba '', kai jis nenurodytas. Sutampantis su programos ar galerijų domenu irgi
     * nepaisomas: kitaip per vieną klaidą .env faile užsidarytų visa svetainė.
     */
    public static function name(): string
    {
        $host = config('ftdsk.help.host');
        $host = is_string($host) ? strtolower(trim($host)) : '';

        return in_array($host, [Subdomains::mainHost(), Subdomains::root()], true) ? '' : $host;
    }

    public static function enabled(): bool
    {
        return self::name() !== '' && (bool) config('ftdsk.help.enabled');
    }

    public static function is(Request $request): bool
    {
        return self::name() !== '' && strtolower($request->getHost()) === self::name();
    }

    /** Adresas pagalbos serveryje: iš konfigūracijos, ne iš Host antraštės. */
    public static function url(string $path = ''): string
    {
        return Subdomains::address(self::name(), $path);
    }

    /** Kviečiama iš RouteMatched (AppServiceProvider), kai užklausa atėjo į pagalbos serverį. */
    public static function guard(Request $request, Route $route): void
    {
        if ($request->is('up')) {
            return;
        }

        abort_unless(self::enabled() && $route->getDomain() === self::name(), 404);
    }
}
