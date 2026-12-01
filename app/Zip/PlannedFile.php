<?php

namespace App\Zip;

/**
 * Vienas failas būsimoje ZIP dalyje.
 */
final readonly class PlannedFile
{
    public function __construct(
        public string $photoId,
        public string $name,
        public string $originalKey,
        public int $bytes,
        public string $sha256,
        public string $crc32,
        public int $seq,
        public int $uploadedAt,
    ) {}

    /**
     * Kiek baitų failas užima archyve be suspaudimo, data descriptor ir ZIP64 (D-041): vietinė antraštė 30 su
     * 4 baitų UTF-8 priedu, kurį deda ZipStream, centrinio katalogo įrašas 46, vardas abiejuose ir pats turinys.
     */
    public function archivedBytes(): int
    {
        return 30 + 4 + 46 + 2 * strlen($this->name) + $this->bytes;
    }
}
