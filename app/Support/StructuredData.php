<?php

namespace App\Support;

/**
 * Viešų puslapių JSON-LD (schema.org): įmonė, svetainė ir programa su kainomis. Kainos – iš config, rekvizitai – tik iš
 * aplinkos; įvertinimų ir atsiliepimų nėra. Tai duomenų blokas, ne scenarijus: CSP „script-src“ jam netaikoma.
 */
final class StructuredData
{
    /** @return array<string, mixed> */
    public static function of(string $locale): array
    {
        $landing = (array) config('ftdsk.landing');
        // Svetainės adresas visuose puslapiuose ir kalbose vienas – numatytosios kalbos pradinis.
        $homeUrl = route(Locales::homeRoute(Locales::default()));
        $price = Euro::format((int) $landing['price_monthly_cents'], $locale);
        $value = fn (string $key): string => trim((string) ($landing[$key] ?? ''));
        // Be pavadinimo įmonės neskelbiame: puslapio apačioje jos tada irgi nėra.
        $organization = $value('company_name') === '' ? null : array_filter([
            '@type' => 'Organization',
            '@id' => $homeUrl.'#organization',
            'name' => $value('company_name'),
            'url' => $homeUrl,
            'email' => $value('contact_email'),
            'identifier' => $value('company_code'),
            'address' => $value('company_address'),
        ]);
        $plan = fn (string $key): string => __("landing.pricing.{$key}.name", [], $locale);

        return [
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $organization,
                array_filter([
                    '@type' => 'WebSite',
                    'name' => __('ftdsk.brand'),
                    'url' => $homeUrl,
                    'inLanguage' => $locale,
                    'publisher' => $organization === null ? null : ['@id' => $organization['@id']],
                ]),
                [
                    '@type' => 'SoftwareApplication',
                    'name' => __('ftdsk.brand'),
                    'description' => __('landing.meta.description', ['price' => $price], $locale),
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'url' => $homeUrl,
                    'offers' => [
                        self::offer($plan('free'), 0, null),
                        self::offer($plan('plus'), (int) $landing['price_monthly_cents'], 'MON'),
                        self::offer($plan('plus'), (int) $landing['price_yearly_cents'], 'ANN'),
                    ],
                ],
            ])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function offer(string $name, int $cents, ?string $unit): array
    {
        $price = number_format($cents / 100, 2, '.', '');
        $offer = ['@type' => 'Offer', 'name' => $name, 'price' => $price, 'priceCurrency' => 'EUR'];

        if ($unit === null) {
            return $offer;
        }

        $offer['priceSpecification'] = ['@type' => 'UnitPriceSpecification', 'price' => $price, 'priceCurrency' => 'EUR', 'unitCode' => $unit];

        // Kol mokėjimai išjungti, ftdsk+ nusipirkti dar negalima.
        if (! config('ftdsk.billing.enabled')) {
            // Konfigūracijoje – mėnuo, o schema.org reikia visos datos.
            $offer['availabilityStarts'] = config('ftdsk.landing.plus_from').'-01';
        }

        return $offer;
    }
}
