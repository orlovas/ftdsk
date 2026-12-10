<?php

namespace App\Zip;

use App\Enums\ZipVariant;
use App\Models\ZipPart;

/**
 * Kokia turi būti viena ZIP dalis. Failai – albumo (įkėlimo) tvarka.
 */
final readonly class PlannedPart
{
    /** Archyvo pabaigos įrašas. */
    public const END_BYTES = 22;

    /**
     * @param  list<PlannedFile>  $files  niekada ne tuščias: ZipPlanner tuščių dalių nekuria
     */
    public function __construct(
        public int $number,
        public array $files,
        public ZipVariant $variant = ZipVariant::Original,
    ) {}

    /** Tikslus būsimo archyvo dydis. */
    public function bytes(): int
    {
        return self::END_BYTES + array_sum(array_map(fn (PlannedFile $file) => $file->archivedBytes(), $this->files));
    }

    /**
     * Pasikeitus nors vienam vardui, turiniui ar tvarkai, maiša kita, todėl kitas ir objekto raktas.
     */
    public function manifestHash(): string
    {
        $lines = array_map(fn (PlannedFile $file) => $file->name."\0".$file->digest."\0".$file->bytes."\n", $this->files);

        return hash('sha256', implode('', $lines));
    }

    /** Tas pats, kaip ZipPart::identity(). */
    public function identity(): string
    {
        return ZipPart::identityOf($this->variant, $this->number, $this->manifestHash());
    }

    public function firstSeq(): int
    {
        return $this->files[0]->seq;
    }

    public function lastSeq(): int
    {
        return $this->files[count($this->files) - 1]->seq;
    }
}
