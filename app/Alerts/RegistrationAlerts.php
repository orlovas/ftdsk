<?php

namespace App\Alerts;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Kasdienis perspėjimas operatoriui apie registracijas (D-319 7, G3). Žinutėje tik skaičiai (D-259, Q-091): be el. pašto
 * adresų, paskyrų vardų ir id. Kai nieko nebuvo – tylu: tuščia žinutė kasdien būtų triukšmas.
 */
final class RegistrationAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    /**
     * Registracijų šuolis (D-347): tik skaičius ir riba, jokių asmens duomenų. Ne dažniau kaip kartą per UTC parą; jei žinutė
     * nepasiekė kanalo, paros žyma nuimama ir kitas paleidimas bandys dar kartą.
     */
    public function spike(int $registered, int $threshold): bool
    {
        if ($registered <= $threshold) {
            return false;
        }

        $key = 'register-alert:'.Carbon::now()->utc()->format('Y-m-d');

        if (! Cache::add($key, true, Carbon::now()->addDays(2))) {
            return false;
        }

        try {
            $sent = $this->sender->send('ftdsk: registrations in 24 h '.$registered.' exceed the threshold '.$threshold.'.', 'Registration spike alert not delivered.');
        } catch (Throwable $exception) {
            // Neišsiųstas perspėjimas neturi uždaryti paros: kitas paleidimas bandys dar kartą.
            Cache::forget($key);

            throw $exception;
        }

        if (! $sent) {
            Cache::forget($key);
        }

        return $sent;
    }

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
