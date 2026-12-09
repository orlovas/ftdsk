<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            'started' => Crypt::encryptString((string) Carbon::now()->getTimestamp()),
            'honeypot' => self::HONEYPOT,
        ];
    }

    public static function passes(Request $request, int $minFillSeconds): bool
    {
        if ((string) $request->input(self::HONEYPOT, '') !== '') {
            return false;
        }

        try {
            $started = (int) Crypt::decryptString((string) $request->input('started'));
        } catch (DecryptException) {
            return false;
        }

        return Carbon::now()->getTimestamp() - $started >= $minFillSeconds;
    }
}
