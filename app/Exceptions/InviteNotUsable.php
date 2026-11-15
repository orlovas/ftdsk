<?php

namespace App\Exceptions;

use App\Enums\InviteStatus;
use RuntimeException;

final class InviteNotUsable extends RuntimeException
{
    public function __construct(public readonly InviteStatus $status)
    {
        parent::__construct("Invite is not usable: {$status->value}");
    }
}
