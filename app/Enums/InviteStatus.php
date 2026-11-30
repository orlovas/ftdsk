<?php

namespace App\Enums;

enum InviteStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Exhausted = 'exhausted';
    case EmailSet = 'email_set';
}
