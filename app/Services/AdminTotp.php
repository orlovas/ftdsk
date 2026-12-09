<?php

namespace App\Services;

use App\Models\Admin;
use InvalidArgumentException;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Symfony\Component\Clock\NativeClock;

/**
 * Administratoriaus antras veiksnys (D-202): TOTP iš programėlės. Kriptografija – biblioteka spomky-labs/otphp,
 * ne savo kodas. Čia paslapties sukūrimas, nuoroda programėlei ir kodo priėmimas (vienkartinis žingsnis).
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
        if ($secret === '' || $email === '') {
            throw new InvalidArgumentException('The TOTP secret and the label must not be empty.');
        }

        $totp = TOTP::createFromSecret($secret, new NativeClock);
        $totp->setLabel($email);
        $totp->setIssuer(self::ISSUER);

        return $totp->getProvisioningUri();
    }

    /**
     * Kodas iš formos lauko: tarpai pašalinami (programėlės rodo „123 456“), ne eilutė – tuščias kodas (atmetamas).
     * Vienoje vietoje prisijungimui ir veiksmo patvirtinimui (step-up).
     */
    public static function codeFrom(mixed $input): string
    {
        return is_string($input) ? (string) preg_replace('/\s+/', '', $input) : '';
    }

    /**
     * Priima kodą, jei jis tinka dabartiniam arba admin.totp_drift_steps ankstesniam žingsniui ir tas žingsnis
     * naujesnis už paskutinį priimtą (D-202, D-203). Žingsnis įrašomas sąlyginiu UPDATE: dvi lygiagrečios užklausos
     * su tuo pačiu kodu negali abi praeiti.
     */
    public function consume(Admin $admin, string $code): bool
    {
        if ($admin->totp_secret === '') {
            return false;
        }

        $totp = TOTP::createFromSecret($admin->totp_secret, new NativeClock);

        if (preg_match('/^\d{'.$totp->getDigits().'}$/', $code) !== 1) {
            return false;
        }
        // Laikas iš Laravel (ne iš NativeClock), kad testuose veiktų travel().
        $current = intdiv(now()->getTimestamp(), $totp->getPeriod());

        for ($step = $current; $step >= $current - (int) config('ftdsk.admin.totp_drift_steps'); $step--) {
            if (! hash_equals($totp->at(max(0, $step * $totp->getPeriod())), $code)) {
                continue;
            }

            return Admin::query()
                ->whereKey($admin->getKey())
                ->where(fn ($query) => $query->whereNull('totp_last_step')->orWhere('totp_last_step', '<', $step))
                ->update(['totp_last_step' => $step]) === 1;
        }

        return false;
    }
}
