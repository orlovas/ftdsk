<?php

namespace App\Support;

/**
 * Instagram ir Messenger atidaro nuorodas savo įterptoje naršyklėje.
 * Joje slapukai negyvena ilgai, todėl pakvietimo ten neaktyvuojame (D-072).
 */
final class InAppBrowser
{
    public static function matches(?string $userAgent): bool
    {
        if ($userAgent === null || $userAgent === '') {
            return false;
        }

        return preg_match('/FBAN|FBAV|FB_IAB|Instagram|Messenger/i', $userAgent) === 1;
    }
}
