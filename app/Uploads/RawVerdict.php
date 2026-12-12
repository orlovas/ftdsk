<?php

namespace App\Uploads;

use App\Models\RawFile;

/**
 * Ką daryti su deklaruotu RAW failu. status – kaip Verdict (upload, done, rejected).
 */
final class RawVerdict
{
    public function __construct(
        public readonly DeclaredFile $file,
        public readonly string $status,
        public readonly ?string $reason = null,
        /** Vardas, kuriuo failas yra ar bus albume: kitoks nei deklaruotas, kai tuo vardu jau yra kito dydžio failas. */
        public readonly string $storedName = '',
        /** Jau pradėta to paties failo eilutė. */
        public readonly ?RawFile $uploading = null,
    ) {}
}
