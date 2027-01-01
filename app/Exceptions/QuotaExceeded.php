<?php

namespace App\Exceptions;

use RuntimeException;

final class QuotaExceeded extends RuntimeException
{
    public function __construct(
        public readonly int $limitBytes,
        public readonly int $usedBytes,
        public readonly int $requestedBytes,
        public readonly bool $raw = false,
        public readonly bool $withTrash = false,
    ) {
        parent::__construct('Storage quota exceeded.');
    }
}
