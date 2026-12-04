<?php

namespace App\Alerts;

/**
 * Kur operatoriui (Sergej) siunčiami perspėjimai: Telegram čatas „ftdsk“ (D-051). Programa kitaip nei per šią sąsają
 * niekur nesiunčia (kaip OriginalStore / ArchiveStore / PreviewStore saugykloms, 9 taisyklė): vietoje ir testuose
 * – žurnalas ar netikras kanalas, tikras Telegram tik gamyboje (config/ftdsk.php, alerts).
 *
 * Žinutė eina į trečiosios šalies serverį, todėl joje nėra nei failų vardų, nei fotografų duomenų: tik skaičiai
 * ir nuotraukų id.
 */
interface AlertChannel
{
    /**
     * @throws AlertChannelUnavailable kai žinutė nepristatyta: kvietėjas ją pakartos vėliau
     */
    public function send(string $message): void;
}
