<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Response;

/**
 * Puslapis, kurio adrese yra vienkartinis žetonas (pakvietimas, prisijungimo ar el. pašto keitimo nuoroda): jis
 * nekešuojamas, o išorinėms svetainėms adresas neperduodamas.
 */
final class TokenPage
{
    public static function harden(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
