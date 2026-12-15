<?php

namespace App\Exceptions;

use RuntimeException;

final class AlbumBlocked extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The album is blocked.');
    }
}
