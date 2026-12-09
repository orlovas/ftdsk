<?php

namespace App\Support;

/**
 * Kas gali būti fotografo adreso dalis ftd.sk/{vardas}/… (B-02, 0.5; D-324): forma, ilgis ir rezervuoti vardai su šablonais
 * (config/ftdsk.php, „names“). Vienintelė vieta, kuri tai sprendžia: ir naujo adreso skyrimas (PhotographerSlug), ir esamų
 * adresų peržiūra (ftdsk:check-reserved).
 */
final class SlugPolicy
{
    public const LENGTH = 'length';

    public const FORMAT = 'format';

    /** Tikslus vardas iš names.reserved. */
    public const NAME = 'name';

    /** Atitinka šabloną iš names.reserved_patterns. */
    public const PATTERN = 'pattern';

    /**
     * Pirma pažeista taisyklė arba null, jei adresas tinka. Forma: [a-z0-9-], ne ilgiau ir ne trumpiau nei account.slug_*,
     * neprasideda ir nesibaigia „-“, nėra „--“ (tai atmeta ir „xn--“).
     *
     * @return self::LENGTH|self::FORMAT|self::NAME|self::PATTERN|null
     */
    public static function violation(string $slug): ?string
    {
        if (mb_strlen($slug) < (int) config('ftdsk.account.slug_min_length') || mb_strlen($slug) > (int) config('ftdsk.account.slug_max_length')) {
            return self::LENGTH;
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1) {
            return self::FORMAT;
        }

        if (in_array($slug, (array) config('ftdsk.names.reserved'), true)) {
            return self::NAME;
        }

        foreach ((array) config('ftdsk.names.reserved_patterns') as $pattern) {
            if (preg_match(self::regex((string) $pattern), $slug) === 1) {
                return self::PATTERN;
            }
        }

        return null;
    }

    /**
     * Šablonas į reguliarųjį reiškinį: „*“ – bet kokia eilutė, „\d“ – skaitmuo, kiti ženklai – patys savimi.
     */
    private static function regex(string $pattern): string
    {
        return '/\A'.strtr(preg_quote($pattern, '/'), ['\\\\d' => '[0-9]', '\\*' => '.*']).'\z/';
    }
}
