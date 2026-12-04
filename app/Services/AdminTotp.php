<?php

namespace App\Services;

use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;

/**
 * Administratoriaus antras veiksnys (D-202): TOTP iš programėlės. Kriptografija – biblioteka spomky-labs/otphp,
 * ne savo kodas. Čia tik paslapties sukūrimas ir nuoroda programėlei; kodo tikrinimas ateis su prisijungimu (A2).
 */
class AdminTotp
{
    /**
     * Kaip įrašas vadinsis autentifikavimo programėlėje.
     */
    private const ISSUER = 'ftdsk';

    /**
     * Nauja atsitiktinė paslaptis (base32, standartiniai parametrai: SHA-1, 6 skaitmenys, 30 s).
     */
    public function newSecret(): string
    {
        return TOTP::generate(new NativeClock)->getSecret();
    }

    /**
     * otpauth:// nuoroda, kurią programėlė priima įvesta ranka arba QR kodu.
     */
    public function provisioningUri(string $secret, string $email): string
    {
        $totp = TOTP::createFromSecret($secret, new NativeClock);
        $totp->setLabel($email);
        $totp->setIssuer(self::ISSUER);

        return $totp->getProvisioningUri();
    }
}
