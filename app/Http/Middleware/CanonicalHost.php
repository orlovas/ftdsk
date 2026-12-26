<?php

namespace App\Http\Middleware;

use App\Support\Subdomains;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Du domenai: pagrindinis (APP_URL, ftdsk.com) ir galerijų šaknis (FTDSK_ROOT_DOMAIN, ftd.sk). Šaknies serveris pats nieko
 * nerodo: fotografo vardą veda į jo subdomeną (302), visa kita – į tą patį kelią pagrindiniame domene (301). Fotografo
 * adresas pagrindiniame domene irgi eina į subdomeną, kai nuorodos į juos įjungtos: galerija turi vieną adresą, nes
 * „__Host-“ slapukai priklauso vienam serveriui. 302, o ne 301: 301 naršyklė įsimena visam laikui, ir būsimas puslapis
 * pagrindiniame domene tokiu vardu pas tą žmogų neatsidarytų. Kai domenas vienas (vietoje, CI), nedaro nieko.
 *
 * Išimtis: rekomendacijos nuorodą ftd.sk/r/{vardas} programa atsako pati, be tarpinio peradresavimo (ReferralController).
 *
 * Adresas sudaromas tik iš konfigūracijos, ne iš Host antraštės. Duomenų bazė neklausiama: ar toks fotografas yra,
 * atsako pats subdomenas. Vardų su programos keliais supainioti negalima: kiekvienas pirmas kelio segmentas yra
 * names.reserved (ReservedNamesTest).
 */
final class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $short = $host === Subdomains::root();

        if (! Subdomains::twoDomains() || (! $short && $host !== Subdomains::mainHost()) || $request->is('up')) {
            return $next($request);
        }

        // Tikras metodas, ne X-HTTP-Method-Override: tokenai ir formos per peradresavimą neina.
        $reads = in_array($request->getRealMethod(), ['GET', 'HEAD'], true);

        if ($short) {
            abort_if(! $reads || $request->is('api/*'), 404);
        }

        [$first, $rest] = explode('/', ltrim($request->getPathInfo(), '/'), 2) + [1 => ''];
        // Ne getQueryString(): šis perrikiuoja ir perkoduoja parametrus.
        $query = (string) $request->server->get('QUERY_STRING');
        $query = $query === '' ? '' : '?'.$query;

        // Kaip maršrutizatorius: galinis „/“ nesiskaito, o %2F – tas pats „/“.
        $code = rtrim(rawurldecode($rest), '/');

        if ($short && $first === 'r' && $code !== '' && ! str_contains($code, '/')) {
            return $next($request);
        }

        $name = Subdomains::eligible($first);

        if ($reads && $name && Subdomains::linksEnabled()) {
            return redirect()->away(Subdomains::url($first, $rest).$query, 302);
        }

        // Vardai – visada 302: 301 naršyklė atsimena, o nuorodos į subdomenus gali būti įjungtos vėliau.
        return $short
            ? redirect()->away(rtrim((string) config('app.url'), '/').$request->getPathInfo().$query, $name ? 302 : 301)
            : $next($request);
    }
}
