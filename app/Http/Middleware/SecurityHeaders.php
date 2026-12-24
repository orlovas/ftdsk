<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Naršyklės saugos antraštės visiems programos atsakymams (web ir admin): Content-Security-Policy, Permissions-Policy,
 * Cross-Origin-Opener-Policy. HSTS, nosniff, X-Frame-Options ir Referrer-Policy ima Caddy (docker/prod/Caddyfile),
 * čia jų nėra.
 *
 * Politika renkama iš konfigūracijos: kol ftdsk.security.csp_enforce išjungta, siunčiama tik
 * Content-Security-Policy-Report-Only (pažeidimai matomi naršyklės konsolėje, nieko neblokuoja).
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $name = config('ftdsk.security.csp_enforce') ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';

        $response->headers->set($name, $this->policy());
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        return $response;
    }

    /**
     * Skriptų ir stilių lapų – tik savi (inline skriptų šablonuose nėra, Uppy vietinis); style="…" atributai
     * leidžiami: plytelių ir viršelio dydžiai bei vidutinė spalva rašomi į juos. Išoriniai adresai – tik iš
     * konfigūracijos: peržiūrų CDN paveikslams, originalų saugykla – tiesioginiam įkėlimui ir atsisiuntimui (PUT, GET).
     */
    private function policy(): string
    {
        $bunny = $this->origin(config('ftdsk.previews.bunny.public_url'));
        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            'style-src-elem' => ["'self'"],
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', $bunny],
            // Saugyklos adresą naršyklei duoda S3OriginalStore: viešasis, o jei jo nėra – tas pats, kuriuo kreipiasi programa.
            // Bunny – web dydžio failams (302 nukreipimas iš /{photo}/web, D-442, D-361).
            'connect-src' => array_unique(["'self'", $this->origin(config('ftdsk.originals.public_endpoint') ?: config('ftdsk.originals.endpoint')), $bunny]),
            'font-src' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            // Mokėjimo forma siunčiama mūsų serveriui, o jis nukreipia į Stripe Checkout (D-484): naršyklė tokį nukreipimą po formos tikrina.
            'form-action' => ["'self'", $this->origin(config('ftdsk.billing.checkout_host'))],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        $parts = [];

        foreach ($directives as $directive => $sources) {
            $parts[] = $directive.' '.implode(' ', array_filter($sources));
        }

        return implode('; ', $parts);
    }

    /**
     * Adreso kilmė (schema, mazgas, prievadas) CSP šaltiniui; tuščias ar netinkamas adresas – į sąrašą nepatenka.
     */
    private function origin(mixed $url): ?string
    {
        $parts = is_string($url) && $url !== '' ? parse_url($url) : false;

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
