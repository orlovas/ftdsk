<?php

namespace App\Support;

/**
 * Slapti žetonai (pakvietimo nuoroda, įrenginio slapukas).
 * Duomenų bazėje saugoma tik maiša, pats žetonas – tik pas naudotoją.
 */
final class SecretToken
{
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
