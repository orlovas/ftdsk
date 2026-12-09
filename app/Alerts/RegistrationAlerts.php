<?php

namespace App\Alerts;

/**
 * Kasdienis perspėjimas operatoriui apie registracijas (D-319 7, G3). Žinutėje tik skaičiai (D-259, Q-091): be el. pašto
 * adresų, paskyrų vardų ir id. Kai nieko nebuvo – tylu: tuščia žinutė kasdien būtų triukšmas.
 */
final class RegistrationAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    /**
     * @param  int  $registered  per paskutines 24 val. sukurta registracijų
     * @param  int  $deleted  šiąnakt ištrinta nepatvirtintų
     * @param  int  $kept  nepatvirtintų, kurių ištrinti negalima (turi albumų ar el. pašto keitimo prašymų): tokių neturėtų būti
     */
    public function daily(int $registered, int $deleted, int $kept): bool
    {
        if ($registered === 0 && $deleted === 0 && $kept === 0) {
            return false;
        }

        $message = 'ftdsk: registrations in 24 h '.$registered.', unconfirmed removed '.$deleted;

        if ($kept > 0) {
            $message .= ', unconfirmed kept because they own data '.$kept;
        }

        return $this->sender->send($message.'.', 'Registration alert not delivered.');
    }
}
