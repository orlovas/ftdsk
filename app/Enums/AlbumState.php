<?php

namespace App\Enums;

/**
 * Albumo būsena, kurią mato fotografas. Žodžiai – lang/lt/ftdsk.php, „status“ (D-123).
 * „Dvi kopijos“ atsiras kartu su antrąja kopija (PR 6).
 */
enum AlbumState: string
{
    case Uploading = 'uploading';
    case Processing = 'processing';
    case Ready = 'ready';

    public function label(): string
    {
        return __('ftdsk.status.'.$this->value);
    }
}
