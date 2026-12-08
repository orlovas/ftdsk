<?php

namespace App\Http;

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

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        /** @var list<string> $supported */
        $supported = config('ftdsk.guest_locale.supported', ['lt', 'en']);

        return $supported;
    }

    public static function default(): string
    {
        return (string) config('ftdsk.guest_locale.default', 'lt');
    }

    public static function isSupported(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::supported(), true);
    }

    public static function resolve(Request $request): string
    {
        $cookie = $request->cookie(self::cookieName());

        if (self::isSupported($cookie)) {
            return $cookie;
        }

        return self::fromAcceptLanguage($request->header('Accept-Language'));
    }

    /**
     * Anglų kalba parenkama tik tada, kai jos prioritetas užklausos antraštėje griežtai didesnis už lietuvių.
     */
    public static function fromAcceptLanguage(?string $header): string
    {
        if (! is_string($header) || trim($header) === '') {
            return self::default();
        }

        $bestEn = 0.0;
        $bestLt = 0.0;

        foreach (explode(',', $header) as $item) {
            $parts = explode(';', trim($item));
            $tag = strtolower(trim($parts[0]));

            if ($tag === '') {
                continue;
            }

            $primary = explode('-', $tag)[0];
            if ($primary !== 'en' && $primary !== 'lt') {
                continue;
            }

            $quality = 1.0;
            foreach (array_slice($parts, 1) as $param) {
                $param = trim($param);
                if (! preg_match('/^q\s*=\s*([01](?:\.\d+)?|\.\d+)$/i', $param, $matches)) {
                    continue;
                }

                $parsed = (float) $matches[1];
                if ($parsed >= 0.0 && $parsed <= 1.0) {
                    $quality = $parsed;
                    break;
                }
            }

            if ($primary === 'en') {
                $bestEn = max($bestEn, $quality);
            } else {
                $bestLt = max($bestLt, $quality);
            }
        }

        return $bestEn > $bestLt ? 'en' : self::default();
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
