<?php

namespace App\Uploads;

use App\Models\Photo;

/**
 * Ką daryti su deklaruotu failu.
 */
final class Verdict
{
    public const UPLOAD = 'upload';

    public const DONE = 'done';

    public const REJECTED = 'rejected';

    private function __construct(
        public readonly DeclaredFile $file,
        public readonly string $status,
        public readonly ?string $reason = null,
        public readonly ?Photo $uploading = null,
        // D-357, tik įkėlimo plane. keepAs – vardas, kuriuo failas būtų įkeltas pasirinkus „palikti abi“ (reikia
        // klausti); uploadAs – vardas, kurį fotografas jau pasirinko, o įkėlimas nutrūko (klausti nereikia).
        public readonly ?string $keepAs = null,
        public readonly ?string $uploadAs = null,
        // Tik „done“: jau priimta nuotrauka, su kuria failas sutapo.
        public readonly ?Photo $existing = null,
    ) {}

    /**
     * Kelti. $uploading – jau pradėta ta paties failo eilutė, jei tokia yra.
     */
    public static function upload(DeclaredFile $file, ?Photo $uploading = null): self
    {
        return new self($file, self::UPLOAD, uploading: $uploading);
    }

    /**
     * Albume tuo pačiu vardu yra kitas failas: fotografas renkasi „pakeisti“ arba „palikti abi“ (D-357).
     */
    public static function collision(DeclaredFile $file, string $keepAs): self
    {
        return new self($file, self::UPLOAD, keepAs: $keepAs);
    }

    /**
     * Pradėtas „palikti abi“ įkėlimas: tęsiamas jau duotu vardu.
     */
    public static function resumeAs(DeclaredFile $file, Photo $uploading): self
    {
        return new self($file, self::UPLOAD, uploading: $uploading, uploadAs: $uploading->original_name);
    }

    /**
     * Toks pat failas (vardas ir dydis) albume jau priimtas (D-075).
     */
    public static function done(DeclaredFile $file, Photo $existing): self
    {
        return new self($file, self::DONE, existing: $existing);
    }

    public static function rejected(DeclaredFile $file, string $reason): self
    {
        return new self($file, self::REJECTED, reason: $reason);
    }

    /**
     * Baitai, kurių paskyros apimtyje dar nėra.
     */
    public function newBytes(): int
    {
        return $this->status === self::UPLOAD && $this->uploading === null ? $this->file->size : 0;
    }
}
