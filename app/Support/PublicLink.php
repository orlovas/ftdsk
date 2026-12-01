<?php

namespace App\Support;

/**
 * Fotografo nuorodos, kurias mato svečiai (D-121). Viena taisyklė ir įrašant (AccountController), ir rodant: į puslapį
 * patenka tik http(s) adresas su domeno vardu arba Instagram vardas. Kitos schemos (javascript:, data:, mailto:,
 * tel: ...), el. paštas, telefono numeris, IP adresas ir „vardas@serveris“ adrese atmetami.
 */
final class PublicLink
{
    /**
     * Domeno raidės: lotyniškos su europietiškais diakritikais (À–ſ). Kitų raštų ir fonetinės abėcėlės raidės bei
     * nematomi ženklai atmetami, kad adresas negalėtų apsimesti kitu (kirilicos „е“ vietoj „e“).
     */
    private const LETTERS = 'a-z\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{17F}';

    private const LABEL = '['.self::LETTERS.'0-9](?:['.self::LETTERS.'0-9-]*['.self::LETTERS.'0-9])?';

    /**
     * Domenas su galūne iš raidių, be prievado; po jo – tik kelias, užklausa ar žymė, be tarpų, valdymo ir
     * formatavimo ženklų (Cc, Cf), „\“, dvigubų kabučių ir „<>“.
     */
    private const ADDRESS = '~^https?://(?:'.self::LABEL.'\.)+(?:['.self::LETTERS.']{2,}|xn--[a-z0-9-]+)(?:[/?#][^\s\p{Cc}\p{Cf}\\\\"<>]*)?$~iuD';

    private const INSTAGRAM_NAME = '~^[a-z0-9_](?:[a-z0-9._]*[a-z0-9_])?$~iD';

    /** Adresas, kurį galima rodyti, arba null. */
    public static function address(mixed $value): ?string
    {
        return self::matching($value, self::ADDRESS, (int) config('ftdsk.account.link_max_length'));
    }

    /** Instagram vardas (be „@“), kurį galima rodyti, arba null. */
    public static function instagramName(mixed $value): ?string
    {
        return self::matching($value, self::INSTAGRAM_NAME, (int) config('ftdsk.account.instagram_max_length'));
    }

    public static function instagramAddress(string $name): string
    {
        return 'https://www.instagram.com/'.$name.'/';
    }

    /** Domenas be „www.“: juo pasirašoma nuoroda į svetainę. */
    public static function host(string $address): string
    {
        return (string) preg_replace('~^https?://(?:www\.)?([^/?#]+).*$~iu', '$1', $address);
    }

    /** „jonas.lt“ → „https://jonas.lt“. Įrašius schemą (bet kokią), reikšmė nekeičiama ir tikrinama kaip yra. */
    public static function withScheme(mixed $input): mixed
    {
        if (! is_string($input) || $input === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $input) === 1) {
            return $input;
        }

        return 'https://'.$input;
    }

    /** „@jonas“ → „jonas“; vien „@“ – tuščia reikšmė. */
    public static function withoutAt(mixed $input): mixed
    {
        if (! is_string($input) || ! str_starts_with($input, '@')) {
            return $input;
        }

        $name = substr($input, 1);

        return $name === '' ? null : $name;
    }

    private static function matching(mixed $value, string $pattern, int $maxLength): ?string
    {
        return is_string($value) && mb_strlen($value) <= $maxLength && preg_match($pattern, $value) === 1 ? $value : null;
    }
}
