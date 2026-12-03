<?php

namespace App\Storage;

use RuntimeException;

/**
 * Kopijos SHA-256 nesutampa su duomenų baze: kopija nelaikoma egzistuojančia (3 invariantas), pakartojimas
 * to paties rezultato neduos, todėl tai ne „Unavailable“.
 */
final class ArchiveMismatch extends RuntimeException
{
    private function __construct(string $message, public readonly bool $existing)
    {
        parent::__construct($message);
    }

    /**
     * Ką tik įrašyta kopija po įrašymo nuskaitoma kitokia.
     */
    public static function copy(string $key, string $expected, string $actual): self
    {
        return new self('Copy of '.$key.' differs after writing: expected '.$expected.', got '.$actual.'.', false);
    }

    /**
     * Perskaityta (atkuriant) kopija kitokia, nei duomenų bazėje.
     */
    public static function stored(string $key, string $expected, string $actual): self
    {
        return new self('Copy of '.$key.' differs from the database: expected '.$expected.', got '.$actual.'.', true);
    }

    /**
     * Po galutiniu raktu jau guli kitoks objektas: jo niekas neperrašo (5 invariantas).
     */
    public static function existing(string $key, string $expected, string $actual): self
    {
        return new self('Object '.$key.' already exists and differs: expected '.$expected.', got '.$actual.'.', true);
    }
}
