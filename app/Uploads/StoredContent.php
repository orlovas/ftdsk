<?php

namespace App\Uploads;

use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Http\Request;

/**
 * S1b: saugykla atsakė 412 – tuo raktu objektas jau yra, ir jis nebūtinai tas failas, kurį naršyklė kėlė (kitas to paties
 * vardo ir dydžio failas, tęsiant nebaigtą įkėlimą). Tada naršyklė atsiunčia savo failo SHA-256, o čia ji sulyginama su
 * objekto. Objektas tik skaitomas, srautu.
 */
final class StoredContent
{
    public function __construct(private readonly OriginalStore $originals) {}

    /**
     * Naršyklės atsiųsta suma arba null, kai nėra ko lyginti (paprastas patvirtinimas po pavykusio PUT).
     */
    public static function declaredChecksum(Request $request): ?string
    {
        $data = $request->validate(['sha256' => ['nullable', 'string', 'regex:/\A[0-9a-f]{64}\z/']]);

        return $data['sha256'] ?? null;
    }

    /**
     * @return bool true tik kai objektas yra ir jo turinys kitoks
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako arba perskaitytas ne visas objektas
     */
    public function differs(string $key, string $sha256): bool
    {
        $size = $this->originals->size($key);

        if ($size === null) {
            return false;
        }

        $stream = $this->originals->read($key);
        $hash = hash_init('sha256');
        $read = hash_update_stream($hash, $stream);
        fclose($stream);

        // Nutrūkęs skaitymas duotų kitą sumą ir tikrą failą paverstų „kitokiu“.
        if ($read !== $size) {
            throw new OriginalStoreUnavailable('Read was cut short for '.$key.': '.$read.' of '.$size.' bytes.');
        }

        return ! hash_equals(hash_final($hash), $sha256);
    }
}
