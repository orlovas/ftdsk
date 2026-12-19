<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Ar Stripe vebhuko užklausa tikrai iš Stripe (rankinis būdas iš Stripe dokumentacijos „Verify webhook signatures
 * manually“, tikrinta 2026-12-18).
 *
 * Antraštė Stripe-Signature – kableliais atskirti „raktas=reikšmė“: t (pasirašymo laikas, sekundės), vienas ar keli v1
 * (HMAC-SHA256 nuo „t.žalias kūnas“ su galinio taško paslaptimi; keli – kai paslaptis keičiama), v0 ir derinimo įrašai
 * (secret, destination, payload). Tikrinami tik t (lygiai vienas) ir v1: kiti nepaisomi, kad nebūtų „downgrade“. Tvarka ir įrašų skaičius
 * nesvarbūs. Kūnas tikrinamas toks, koks atėjo: suformatuotas iš naujo JSON netinka.
 *
 * Senas ar ateities t (daugiau nei ftdsk.billing.webhook_tolerance_seconds) atmetamas – apsauga nuo pakartoto siuntimo.
 * Tuščia paslaptis niekada nepriima: nesukonfigūruotas serveris neturi priimti bet ko.
 */
final class StripeSignature
{
    public static function verify(string $payload, string $header, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $entry) {
            [$key, $value] = array_pad(explode('=', trim($entry), 2), 2, '');

            if ($key === 't') {
                // Du t – sugadinta ar suklastota antraštė: nespėliojame, kurį imti.
                if ($timestamp !== null || ! ctype_digit($value)) {
                    return false;
                }

                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $tolerance = (int) config('ftdsk.billing.webhook_tolerance_seconds');

        if (abs(Carbon::now()->getTimestamp() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
