<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Kiek laiškų su nuoroda galima siųsti vienam adresui (D-073): prisijungimo ir registracijos formos riba ta pati.
 * Tai adreso apsauga nuo užversto laiškais, o ne registracijų riba. Skaitikliai bendri, todėl registracija ir
 * prisijungimas to paties adreso paros lubų neviršija kartu.
 */
final class LoginMailLimiter
{
    /**
     * Ar dar galima siųsti laišką šiuo adresu; jei taip – laiškas įskaitomas. Su tinklu (prisijungimas) riba vienam adresui
     * iš to paties tinklo neleidžia vienam tinklui užversti pašto ir kartu neužrakina savininko, kuris prašo iš savo tinklo.
     * Be tinklo (registracija) – tik paros lubos; registracijų iš vieno tinklo ribą taiko maršruto throttle:register (D-415, keičia D-319).
     */
    public function attempt(string $email, ?string $network = null): bool
    {
        $decay = 60 * (int) config('ftdsk.login.decay_minutes');
        $perDay = 'login-email-day:'.hash('sha256', $email);
        $perNetwork = $network !== null ? 'login-email:'.hash('sha256', $email.'|'.$network) : null;
        $maxPerDay = (int) config('ftdsk.login.max_letters_per_email_per_day');
        $maxPerNetwork = (int) config('ftdsk.login.max_letters_per_email_and_network');

        if (RateLimiter::tooManyAttempts($perDay, $maxPerDay)) {
            return false;
        }

        if ($perNetwork !== null && RateLimiter::hit($perNetwork, $decay) > $maxPerNetwork) {
            return false;
        }

        return RateLimiter::hit($perDay, 24 * 60 * 60) <= $maxPerDay;
    }
}
