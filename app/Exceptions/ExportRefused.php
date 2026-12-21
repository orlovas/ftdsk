<?php

namespace App\Exceptions;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Naujas eksportas dabar nepradedamas. $nextAt – kada fotografas galės prašyti vėl; null – ankstesnis dar ruošiamas.
 */
final class ExportRefused extends RuntimeException
{
    public function __construct(public readonly ?Carbon $nextAt = null)
    {
        parent::__construct($nextAt === null ? 'An export is already being prepared.' : 'The next export is allowed later.');
    }
}
