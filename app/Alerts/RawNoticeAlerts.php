<?php

namespace App\Alerts;

/**
 * Laiškas apie RAW ištrynimą neišėjo, o RAW pagal datą vis tiek bus ištrinti (Q-121, Q-125): operatorius turi suspėti
 * parašyti pats. Žinutėse tik skaičiai ir paskyrų id (D-259).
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

    /**
     * @param  list<string>  $accountIds
     */
    public function noAddress(array $accountIds, int $days): bool
    {
        return $this->sender->send(
            'ftdsk: RAW files will be erased in '.$days.' days, but these accounts have no email address: '.implode(', ', $accountIds).'.',
            'RAW notice alert not delivered.',
        );
    }
}
