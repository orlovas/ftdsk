<?php

namespace App\Services;

use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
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
     * Paslapties ilgis baitais: 160 bitų, kaip rekomenduoja RFC 4226 (SHA-1). Base32 tai 32 ženklai – juos dar
     * galima įvesti į programėlę ranka. TOTP::generate() imtų 64 baitus (103 ženklus).
     */
    private const SECRET_BYTES = 20;

    /**
     * Nauja atsitiktinė paslaptis (base32 be lygybės ženklų). Kodo parametrai standartiniai: SHA-1, 6 skaitmenys, 30 s.
     */
    public function newSecret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(self::SECRET_BYTES));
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
