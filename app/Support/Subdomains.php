<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Fotografų subdomenai <vardas>.ftd.sk (D-281, G4). Čia – vienintelė vieta, kuri sprendžia, ar užklausos serveris yra
 * subdomenas ir ką jame galima: tik galerijos maršrutai (gallery.sub.*) ir trys bendri (kalbos perjungiklis, vietinės peržiūros, robots.txt).
 * Kabinetas, prisijungimas, administravimas ir pradinis puslapis subdomene – 404: slapukai (`__Host-`, be domain) ten
 * vis tiek atskiri, o fotografo adreso dalis neturi tapti antru įėjimu į paskyrą.
 *
 * Šaknis – FTDSK_ROOT_DOMAIN arba APP_URL serveris (vietoje ir CI – localhost, todėl *.localhost). Kiekvienas subdomenas,
 * kurio vardo SlugPolicy nepriima (www, admin, ftdsk…, per trumpas), – 404; kelio adresų {serveris}/{vardas}/{galerija} tai nekeičia.
 */
final class Subdomains
{
    /** Maršrutai, kurie veikia ir subdomene (nėra gallery.sub.*). */
    private const SHARED_ROUTES = ['gallery.locale', 'previews.local', 'robots'];

    public static function root(): string
    {
        $root = config('ftdsk.subdomains.root');

        return is_string($root) && $root !== '' ? strtolower($root) : self::mainHost();
    }

    /** Pagrindinio domeno (APP_URL) serveris: pradinis puslapis, kabinetas, mokėjimai, laiškų nuorodos. */
    public static function mainHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** Ar galerijoms skirtas atskiras domenas: tada peradresavimus sprendžia CanonicalHost. */
    public static function twoDomains(): bool
    {
        return self::root() !== self::mainHost();
    }

    /**
     * Dalis prieš šaknį („jonas“ iš jonas.ftd.sk) arba null, jei serveris ne šaknies subdomenas. Gali būti tuščia ar su
     * taškais (a.b.ftd.sk): tokia dalis nėra tinkamas vardas, todėl užklausa atmetama.
     */
    public static function label(string $host): ?string
    {
        $root = self::root();
        $host = strtolower($host);

        if ($root === '' || ! str_ends_with($host, '.'.$root)) {
            return null;
        }

        return substr($host, 0, -strlen($root) - 1);
    }

    /** Ar nuorodos „pasidalinti“ ir laiškuose veda į subdomeną (FTDSK_SUBDOMAIN_LINKS): įjungiama, kai veikia wildcard TLS (G5). */
    public static function linksEnabled(): bool
    {
        return self::root() !== '' && (bool) config('ftdsk.subdomains.links');
    }

    /** Subdomeno adresas: schema ir prievadas – iš APP_URL, vardas ir šaknis – kaip routes/web.php. */
    public static function url(string $label, string $path = ''): string
    {
        return self::address($label.'.'.self::root(), $path);
    }

    /** Adresas pačioje šaknyje (ftd.sk/r/…), kai domenas vienas – jame. */
    public static function rootUrl(string $path): string
    {
        return self::address(self::root(), $path);
    }

    /** Adresas nurodytame serveryje: schema ir prievadas – iš APP_URL (galerijoms ir pagalbos serveriui). */
    public static function address(string $host, string $path): string
    {
        $app = parse_url((string) config('app.url'));
        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return ($app['scheme'] ?? 'https').'://'.$host.$port.'/'.ltrim($path, '/');
    }

    /** Ar šį vardą galima rodyti subdomene: ta pati taisyklė kaip naujam adresui (SlugPolicy). */
    public static function eligible(string $label): bool
    {
        return SlugPolicy::violation($label) === null;
    }

    /**
     * Kviečiama iš RouteMatched (AppServiceProvider): subdomene leidžia tik galerijos maršrutus su tinkamu vardu.
     */
    public static function guard(Request $request, Route $route): void
    {
        $label = self::label($request->getHost());

        if ($label === null) {
            return;
        }

        $name = (string) $route->getName();

        // Zarezervuotas ar netinkamas vardas – 404 visiems maršrutams, ir bendriems (SHARED_ROUTES).
        abort_unless(self::eligible($label), 404);

        abort_unless(str_starts_with($name, 'gallery.sub.') || in_array($name, self::SHARED_ROUTES, true), 404);
    }
}
