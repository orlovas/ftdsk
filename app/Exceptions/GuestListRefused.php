<?php

namespace App\Exceptions;

use RuntimeException;

/** Svečio sąrašo pakeisti ar pateikti negalima. $reason – API klaidos kodas (docs/favorites.md). */
final class GuestListRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
