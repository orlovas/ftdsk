<?php

namespace App\Support;

use App\Http\CurrentDevice;
use App\Http\GuestLocale;
use App\Models\Account;
use App\Models\DeviceSession;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vienintelė vieta, kuri žino, kokios kalbos yra ir kuri iš jų taikoma užklausai (LOC1).
 *
 * Sąrašas – `ftdsk.locales` (pirma kalba – numatytoji). Kalba parenkama pagal tai, kas užklausoje yra:
 *  - pradinis puslapis – pagal adresą (maršruto numatytoji reikšmė `locale`: `/` ir `/en`);
 *  - prisijungęs fotografas – pagal paskyros `locale` (nenurodyta – numatytoji; svečio slapukas ir Accept-Language
 *    kabineto neveikia);
 *  - svečias – pagal slapuką, jo nėra – pagal Accept-Language (GuestLocale).
 * Kodai `lt`, `en` ir jų palyginimai kode – tik čia ir konfigūracijoje (tests/Architecture/LocalesTest).
 */
final class Locales
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        /** @var array<string, array{og: string, date: string}> $locales */
        $locales = config('ftdsk.locales');

        return array_map('strval', array_keys($locales));
    }

    public static function default(): string
    {
        return self::all()[0];
    }

    public static function isSupported(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::all(), true);
    }

    /**
     * Kita kalba kalbos perjungimui (dvi kalbos – antroji; daugiau – pirma ne ta pati).
     */
    public static function other(string $locale): string
    {
        foreach (self::all() as $candidate) {
            if ($candidate !== $locale) {
                return $candidate;
            }
        }

        return $locale;
    }

    /**
     * Open Graph kalbos kodas (lt_LT).
     */
    public static function og(string $locale): string
    {
        return (string) config('ftdsk.locales.'.$locale.'.og');
    }

    /**
     * Carbon isoFormat šablonas ilgai datai šia kalba.
     */
    public static function dateFormat(string $locale): string
    {
        return (string) config('ftdsk.locales.'.$locale.'.date');
    }

    /**
     * Viešo puslapio maršruto vardas: numatytoji kalba – `<puslapis>`, kitos – `<puslapis>.<kalba>`.
     */
    public static function pageRoute(string $page, string $locale): string
    {
        return $locale === self::default() ? $page : $page.'.'.$locale;
    }

    /** Pradinio puslapio maršruto vardas. */
    public static function homeRoute(string $locale): string
    {
        return self::pageRoute('home', $locale);
    }

    /**
     * Viešo puslapio adresai visomis kalbomis: hreflang pačiame puslapyje ir sitemap.xml.
     *
     * @return array<string, string> kalba => adresas
     */
    public static function pageUrls(string $page): array
    {
        $urls = [];

        foreach (self::all() as $locale) {
            $urls[$locale] = route(self::pageRoute($page, $locale));
        }

        return $urls;
    }

    /**
     * Paskyros pasirinkta kalba arba null (taikoma numatytoji).
     */
    public static function ofAccount(?Account $account): ?string
    {
        $locale = $account?->locale;

        return self::isSupported($locale) ? $locale : null;
    }

    /** Prisijungusio fotografo kalba: kabineto ir teisinių puslapių, kuriuos jis atsidaro iš kabineto. */
    public static function ofDevice(DeviceSession $device): string
    {
        return self::ofAccount($device->account) ?? self::default();
    }

    public static function resolve(Request $request): string
    {
        $route = $request->route();
        $fromUrl = $route instanceof Route ? ($route->defaults['locale'] ?? null) : null;

        if (self::isSupported($fromUrl)) {
            return $fromUrl;
        }

        $device = $request->attributes->get(CurrentDevice::ATTRIBUTE);

        if ($device instanceof DeviceSession) {
            return self::ofDevice($device);
        }

        return GuestLocale::resolve($request);
    }

    /**
     * Vykdo užklausą jai parinkta kalba ir po to (net po klaidos) grąžina ankstesnę: bendras abiejų middleware kūnas.
     *
     * @param  Closure(Request): Response  $next
     */
    public static function within(Request $request, Closure $next): Response
    {
        $restore = self::activate(self::resolve($request));

        try {
            return $next($request);
        } finally {
            $restore();
        }
    }

    /**
     * Įjungia kalbą vertimams, datoms ir skaičiams; grąžina funkciją, kuri grąžina ankstesnę būseną.
     *
     * @return callable(): void
     */
    public static function activate(string $locale): callable
    {
        $app = App::getLocale();
        $carbon = Carbon::getLocale();
        $number = Number::defaultLocale();

        App::setLocale($locale);
        Carbon::setLocale($locale);
        Number::useLocale($locale);

        return static function () use ($app, $carbon, $number): void {
            App::setLocale($app);
            Carbon::setLocale($carbon);
            Number::useLocale($number);
        };
    }
}
