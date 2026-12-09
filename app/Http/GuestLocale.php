<?php

namespace App\Http;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie as CookieFacade;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Svečio kalbos parinkimas viešojoje galerijoje (D-062, D-096): slapukas visada viršesnis už Accept-Language.
 */
final class GuestLocale
{
    public static function cookieName(): string
    {
        return (string) config('ftdsk.guest_locale.cookie', 'ftdsk_guest_locale');
    }

    public static function default(): string
    {
        return Locales::default();
    }

    public static function isSupported(mixed $value): bool
    {
        return Locales::isSupported($value);
    }

    public static function resolve(Request $request): string
    {
        $cookie = $request->cookie(self::cookieName());

        if (is_string($cookie) && self::isSupported($cookie)) {
            return $cookie;
        }

        $header = $request->header('Accept-Language');

        return self::fromAcceptLanguage(is_string($header) ? $header : null);
    }

    /**
     * Ne numatytoji kalba parenkama tik tada, kai jos prioritetas antraštėje griežtai didesnis už numatytosios ir visų
     * ankstesnių; lygiu atveju lieka numatytoji.
     */
    public static function fromAcceptLanguage(?string $header): string
    {
        if (! is_string($header) || trim($header) === '') {
            return self::default();
        }

        $best = array_fill_keys(Locales::all(), 0.0);

        foreach (explode(',', $header) as $item) {
            $parts = explode(';', trim($item));
            $primary = explode('-', strtolower(trim($parts[0])))[0];

            if (! array_key_exists($primary, $best)) {
                continue;
            }

            $quality = 1.0;
            foreach (array_slice($parts, 1) as $param) {
                if (! preg_match('/^q\s*=\s*([01](?:\.\d+)?|\.\d+)$/i', trim($param), $matches)) {
                    continue;
                }

                $parsed = (float) $matches[1];
                if ($parsed >= 0.0 && $parsed <= 1.0) {
                    $quality = $parsed;
                    break;
                }
            }

            $best[$primary] = max($best[$primary], $quality);
        }

        $chosen = self::default();
        foreach ($best as $locale => $quality) {
            if ($quality > $best[$chosen]) {
                $chosen = (string) $locale;
            }
        }

        return $chosen;
    }

    public static function makeCookie(string $locale): Cookie
    {
        return CookieFacade::make(
            self::cookieName(),
            $locale,
            (int) config('ftdsk.guest_locale.lifetime_minutes', 60 * 24 * 365),
        );
    }
}
