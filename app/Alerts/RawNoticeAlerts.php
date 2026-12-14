<?php

namespace App\Alerts;

/**
 * Laiškas apie RAW ištrynimą neišėjo, o RAW pagal datą vis tiek bus ištrinti (Q-121, Q-125): operatorius turi suspėti
 * parašyti pats. Žinutėse tik skaičiai ir paskyros id (D-259).
 */
final class RawNoticeAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    public function failed(string $accountId, int $days): void
    {
        $this->sender->send(
            'ftdsk: the RAW erase notice ('.$days.' days left) was not sent for account '.$accountId.'.',
            'RAW notice alert not delivered.',
        );
    }

    public function noAddress(int $accounts, int $days): void
    {
        $this->sender->send(
            'ftdsk: RAW files will be erased in '.$days.' days, but '.$accounts.' account(s) have no email address.',
            'RAW notice alert not delivered.',
        );
    }
}
