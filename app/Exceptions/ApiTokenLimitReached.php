<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Paskyra jau turi tiek aktyvių tokenų, kiek leidžiama (L7).
 */
final class ApiTokenLimitReached extends RuntimeException
{
    public function __construct(public readonly int $limit)
    {
        parent::__construct('The account already has '.$limit.' active API tokens.');
    }
}
