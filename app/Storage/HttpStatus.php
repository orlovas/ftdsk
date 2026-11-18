<?php

namespace App\Storage;

/**
 * Kada saugyklos HTTP atsakymas yra atsisakymas, o ne laikinas sutrikimas: 4xx (neteisingas raktas, nėra objekto,
 * nėra teisių) pakartojus tas pats. 408 ir 429 – laikini. Atsisakymas tampa paprasta klaida ir eikvoja „tries“,
 * tad blogas nustatymas matomas per kelias minutes, o ne po dviejų valandų atidėjimų.
 */
final class HttpStatus
{
    public static function isRefusal(?int $status): bool
    {
        return $status !== null && $status >= 400 && $status < 500 && ! in_array($status, [408, 429], true);
    }
}
