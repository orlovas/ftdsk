<?php

namespace Tests\Support;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;

/**
 * Kanalas testams: žinutės renkamos atmintyje, niekur nesiunčiamos.
 */
final class FakeAlertChannel implements AlertChannel
{
    /** @var list<string> */
    public array $messages = [];

    /** Kanalas neatsako (Telegram neprieinamas): send() meta AlertChannelUnavailable ir žinutė nelaikoma išsiųsta. */
    public bool $down = false;

    public function send(string $message): void
    {
        if ($this->down) {
            throw new AlertChannelUnavailable('The fake channel is down.');
        }

        $this->messages[] = $message;
    }
}
