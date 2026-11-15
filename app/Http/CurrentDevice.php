<?php

namespace App\Http;

use App\Models\DeviceSession;
use Illuminate\Http\Request;
use LogicException;

/**
 * Prisijungęs įrenginys, kurį į užklausą įdeda AuthenticateDevice.
 */
final class CurrentDevice
{
    public const ATTRIBUTE = 'ftdsk.device';

    public static function of(Request $request): DeviceSession
    {
        $device = $request->attributes->get(self::ATTRIBUTE);

        if (! $device instanceof DeviceSession) {
            throw new LogicException('Route is not protected by AuthenticateDevice.');
        }

        return $device;
    }
}
