<?php

namespace App\Alerts;

use Illuminate\Support\Facades\Log;

/**
 * Vietinis kanalas: žinutė tik žurnale, niekur nesiunčiama. Numatytasis (ALERTS_DRIVER=log).
 */
final class LogAlertChannel implements AlertChannel
{
    public function send(string $message): void
    {
        Log::warning('Alert (log channel, not sent anywhere).', ['message' => $message]);
    }
}
