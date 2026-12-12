<?php

namespace App\Support;

use RuntimeException;

/**
 * Laikino failo (tmpfile()) kelias disko komandoms: age, pg_restore, libvips ir objektų saugyklos įkėlimui skaito failą pagal kelią.
 * Vienoje vietoje: stream_get_meta_data() „uri“ tipas PHPStan požiūriu nėra garantuotas.
 */
final class StreamPath
{
    /**
     * @param  resource  $stream
     */
    public static function of($stream): string
    {
        $uri = stream_get_meta_data($stream)['uri'] ?? null;

        if (! is_string($uri) || $uri === '') {
            throw new RuntimeException('The stream has no file path.');
        }

        return $uri;
    }
}
