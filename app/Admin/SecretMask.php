<?php

namespace App\Admin;

use RuntimeException;

/**
 * Vienintelė vieta, kur administravimo ekranuose slepiami paslaptys klaidų tekste (C4).
 * HTTP kliento klaida rašo visą adresą („… for https://api.telegram.org/bot<TOKEN>/…“), o pasirašytos
 * S3 nuorodos savo parašą ir raktą neša užklausos eilutėje, todėl slepiama:
 *  1) user:pass@ adreso viduje,
 *  2) Telegram boto žetonas,
 *  3) visa adreso užklausos eilutė (nuo „?“ iki tarpo).
 * Kitas tekstas nekeičiamas.
 */
final class SecretMask
{
    public const MASK = '***';

    public static function apply(string $text): string
    {
        // Prisijungimo duomenys adreso autoritete: schema://naudotojas:slaptažodis@serveris.
        // „/“ ir „?“ į grupę nepatenka, todėl el. paštas adreso kelyje nesumaskuojamas.
        $text = self::replace('~(://)[^\s/?#@]+@~', '$1'.self::MASK.'@', $text);

        // Telegram boto žetonas: bot<skaičiai>:<raidės, skaičiai, _ ir ->.
        $text = self::replace('~bot\d+:[A-Za-z0-9_-]+~', 'bot'.self::MASK, $text);

        // Visa užklausos eilutė: X-Amz-Signature, X-Amz-Credential ir bet kas kitas po „?“.
        return self::replace('~([a-z][a-z0-9+.-]*://[^\s?]*)\?\S*~i', '$1?'.self::MASK, $text);
    }

    /** Klaida nenuryjama (08 taisyklė 14): nepavykusi kaukė – išimtis, o ne neslepiamas tekstas. */
    private static function replace(string $pattern, string $replacement, string $text): string
    {
        $result = preg_replace($pattern, $replacement, $text);

        if ($result === null) {
            throw new RuntimeException('SecretMask: '.preg_last_error_msg());
        }

        return $result;
    }
}
