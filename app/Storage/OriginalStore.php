<?php

namespace App\Storage;

use DateTimeInterface;
use RuntimeException;

/**
 * Originalų saugykla. Vienintelis kelias prie jos iš programos kodo (B-02, 0.4, 6 invariantas).
 * Metodų, kurie trina ar perrašo objektą, čia nėra tyčia (1 ir 2 invariantai). Vienintelis rašymas iš programos –
 * writeZip(): jis rašo tik į „z/“ ir prieš rašydamas tikrina, ar objekto dar nėra.
 */
interface OriginalStore
{
    /**
     * Pasirašyta nuoroda, kuria naršyklė pati įkelia objektą į saugyklą (PUT).
     */
    public function uploadUrl(string $key, DateTimeInterface $expiresAt): string;

    /**
     * Pasirašyta nuoroda, kuria naršyklė pati atsisiunčia originalą (GET, D-033): baitai į programą nepatenka
     * (4 invariantas). Rakte failo vardo nėra, todėl vardą nurodo pati nuoroda: atsakymas gauna
     * Content-Disposition su originaliu vardu (D-141, Q-022) ir Content-Type pagal jį, nepriklausomai nuo to,
     * ką naršyklė atsiuntė įkeldama.
     */
    public function downloadUrl(string $key, string $filename, string $contentType, DateTimeInterface $expiresAt): string;

    /**
     * Objekto dydis baitais arba null, jei objekto nėra.
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako arba atsako klaida
     */
    public function size(string $key): ?int;

    /**
     * Originalo turinys srautu: apdorojimas jį skaito vieną kartą (D-043). Tik skaitymas.
     *
     * @return resource
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx): bandyti vėliau
     * @throws RuntimeException kai saugykla atsisako (4xx: objekto nėra, nėra teisių): pakartojimas nepadės
     */
    public function read(string $key);

    /**
     * Įrašo ZIP dalį gabalais (multipart, D-039). Jei objektas tokiu raktu jau yra, jis neperrašomas ir gabalai
     * net neimami. Tai patikrinimas prieš rašymą, ne užraktas: tą patį raktą vienu metu turi statyti tik vienas
     * procesas. Nepavykus (išimtis, ne nutrauktas procesas) nebaigtas įkėlimas atšaukiamas ir objektas neatsiranda.
     *
     * @param  iterable<string>  $chunkFiles  vietinių failų keliai iš eilės; kiekvienas, išskyrus paskutinį, ne mažesnis
     *                                        nei 5 MiB (S3 riba); paėmus kitą, ankstesnį failą galima perrašyti
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx)
     * @throws RuntimeException kai saugykla atsisako (4xx); jei atsisako jau patikrinimas, ar objektas yra, –
     *                          OriginalStoreUnavailable, kaip size()
     */
    public function writeZip(ZipKey $key, iterable $chunkFiles): void;
}
