<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Šlamšto apsauga viešoms formoms be išorinių paslaugų (D-273, D-308): paslėptas laukas ir mažiausias pildymo laikas.
 * Naudoja pranešimo forma (/pranesti) ir registracija (/registracija); mažiausią laiką kiekviena forma paduoda sava.
 * Šlamštu palaikytas pateikimas gauna tą patį atsakymą kaip tikras, bet niekur neįrašomas.
 */
final class HumanCheck
{
    /** Paslėpto lauko vardas: žmogus jo nemato ir nepildo. */
    public const HONEYPOT = 'homepage';

    /**
     * Du formos laukai: užšifruota pildymo pradžia (robotas negali jos pasukti atgal) ir paslėpto lauko vardas.
     *
     * @return array{started: string, honeypot: string}
     */
    public static function fields(): array
    {
        return [
            'started' => Crypt::encryptString(Carbon::now()->getTimestamp().':'.bin2hex(random_bytes(16))),
            'honeypot' => self::HONEYPOT,
        ];
    }

    /** Paslėptas laukas užpildytas: tai robotas, žmogus jo nemato (masyvas ar bet kas ne tuščia taip pat). */
    public static function trapped(Request $request): bool
    {
        $value = $request->input(self::HONEYPOT, '');

        return $value !== '' && $value !== null;
    }

    public static function passes(Request $request, int $minFillSeconds): bool
    {
        return self::verdict($request, $minFillSeconds) === 'ok';
    }

    /**
     * @return 'ok'|'trapped'|'fast'|'stale'|'invalid' ok – praėjo; trapped – užpildytas paslėptas laukas; fast – per greitai;
     *                                                 stale – žymė pasenusi arba jau panaudota; invalid – žymės nėra ar ji sugadinta
     */
    public static function verdict(Request $request, int $minFillSeconds): string
    {
        if (self::trapped($request)) {
            return 'trapped';
        }

        $token = $request->input('started');

        if (! is_string($token) || $token === '') {
            return 'invalid';
        }

        try {
            $raw = Crypt::decryptString($token);
        } catch (DecryptException) {
            return 'invalid';
        }

        $parts = explode(':', $raw, 2);
        $started = (int) $parts[0];
        $nonce = $parts[1] ?? null;

        $elapsed = Carbon::now()->getTimestamp() - $started;
        $maxAge = (int) config('ftdsk.human_check.max_age_seconds');

        if ($elapsed < $minFillSeconds) {
            return 'fast';
        }

        if ($elapsed > $maxAge) {
            return 'stale';
        }

        if ($nonce !== null && $nonce !== '') {
            // Viena žymė tinka tik vienam sėkmingam pateikimui; per greitas bandymas jos nesudegina.
            return Cache::add('human-check:'.$nonce, true, $maxAge) ? 'ok' : 'stale';
        }

        // Be atsitiktinio skaičiaus: forma, išduota prieš šį pakeitimą; galioja iki to paties senumo ribos.
        return 'ok';
    }
}
