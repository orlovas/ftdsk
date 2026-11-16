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
    ) {}

    /**
     * Kelti. $uploading – jau pradėta ta paties failo eilutė, jei tokia yra.
     */
    public static function upload(DeclaredFile $file, ?Photo $uploading = null): self
    {
        return new self($file, self::UPLOAD, uploading: $uploading);
    }

    /**
     * Toks pat failas (vardas ir dydis) albume jau priimtas (D-075).
     */
    public static function done(DeclaredFile $file): self
    {
        return new self($file, self::DONE);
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
