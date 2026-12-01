<?php

namespace App\Storage;

use RuntimeException;

/**
 * Nukopijuoja originalą į vietinį failą vienu skaitymu ir kartu suskaičiuoja, kas atėjo. Ar tai tas pats failas,
 * sprendžia kvietėjas: apdorojimas (D-043) ir ZIP sudarymas.
 */
final class OriginalCopy
{
    private const CHUNK_BYTES = 1024 * 1024;

    public function __construct(private readonly OriginalStore $originals) {}

    /**
     * @param  resource  $target  laikino failo rankenėlė; ją uždaro iškvietėjas
     * @return array{string, string, int} CRC32 (8 hex), SHA-256 (64 hex), baitų skaičius
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar skaitymas nutrūko
     */
    public function copy(string $key, $target): array
    {
        $source = $this->originals->read($key);

        $crc32 = hash_init('crc32b');
        $sha256 = hash_init('sha256');
        $bytes = 0;

        try {
            while (! feof($source)) {
                $chunk = fread($source, self::CHUNK_BYTES);

                if ($chunk === false || stream_get_meta_data($source)['timed_out']) {
                    // Nutrūkęs ar per lėtas skaitymas yra saugyklos sutrikimas, ne nuotraukos kaltė: užduotis atidedama.
                    throw new OriginalStoreUnavailable('Reading '.$key.' failed or timed out.');
                }

                hash_update($crc32, $chunk);
                hash_update($sha256, $chunk);

                if (fwrite($target, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Writing to the temporary file failed.');
                }

                $bytes += strlen($chunk);
            }

            if (! fflush($target)) {
                throw new RuntimeException('Flushing the temporary file failed.');
            }
        } finally {
            fclose($source);
        }

        return [hash_final($crc32), hash_final($sha256), $bytes];
    }
}
