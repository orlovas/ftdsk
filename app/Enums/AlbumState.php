<?php

namespace App\Enums;

/**
 * Albumo būsena, kurią mato fotografas. Žodžiai – lang/lt/ftdsk.php, „status“ (D-123). „Dvi kopijos“ skaičiuojama
 * iš nuotraukų archived_at (Album::holdsTwoCopies()), atskiro stulpelio nėra (D-171).
 */
enum AlbumState: string
{
    case Uploading = 'uploading';
    case Processing = 'processing';
    case Ready = 'ready';
    case TwoCopies = 'two_copies';

    public function label(): string
    {
        return __('ftdsk.status.'.$this->value);
    }

    /**
     * Visos nuotraukos paruoštos: „Paruošta“ ir „Dvi kopijos“. Sąraše tik tokia būsena nepritemdoma.
     */
    public function isDone(): bool
    {
        return $this === self::Ready || $this === self::TwoCopies;
    }
}
