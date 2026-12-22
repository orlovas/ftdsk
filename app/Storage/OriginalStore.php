<?php

namespace App\Storage;

use DateTimeInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Originalų saugykla. Vienintelis kelias prie jos iš programos kodo (B-02, 0.4, 6 invariantas).
 * Perrašančių metodų čia nėra tyčia (1 invariantas); vienintelis trinantis – erase() (2 invarianto išimtis,
 * D-364). Iš programos rašoma tik keturiais būdais: writeZip() į „z/“ ir restore() į „o/“ (dingusio originalo atkūrimas) – tik
 * tada, kai objekto dar nėra; writeExport() į „e/“ ir writeInvoice() į „i/“ savo paties failą gali perrašyti.
 */
interface OriginalStore
{
    /**
     * Pasirašyta nuoroda, kuria naršyklė pati įkelia objektą į saugyklą (PUT). Pasirašomas ir dydis: saugykla
     * priima tik lygiai $bytes baitų (užsakytas failo dydis), todėl pagal nuorodą didesnio objekto įkelti negalima.
     */
    public function uploadUrl(string $key, int $bytes, DateTimeInterface $expiresAt): string;

    /**
     * Antraštės, kurias naršyklė privalo siųsti kartu su uploadUrl nuoroda (jos pasirašytos). Su „If-None-Match: *“
     * saugykla atsako 412, jei objektas jau yra: nuoroda, dar galiojanti po įkėlimo, originalo neperrašo (1 invariantas).
     *
     * @return array<string, string>
     */
    public function uploadHeaders(): array;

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
     * Grąžina dingusį originalą iš vietinio failo tuo pačiu raktu (5 invariantas). Esamas objektas neperrašomas:
     * pirma tikrinama, o pats rašymas dar ir sąlyginis (If-None-Match: *). Ar failo turinys teisingas, tikrina
     * kvietėjas: prieš kvietimą ir, perskaitęs atgal, po jo.
     *
     * @param  string  $file  vietinio failo kelias
     * @return bool false, kai objektas jau yra ir nieko neįrašyta
     *
     * @throws InvalidArgumentException kai raktas ne „o/“ srityje
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx, vienu metu vykstantis rašymas)
     * @throws RuntimeException kai saugykla atsisako (4xx)
     */
    public function restore(string $key, string $file): bool;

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

    /**
     * Įrašo eksporto duomenų failą (JSON, D-450). Pakartojus po klaidos – perrašo: tai ne originalas, o svarbu naujausias turinys.
     *
     * @param  string  $file  vietinio failo kelias
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx)
     * @throws RuntimeException kai saugykla atsisako (4xx)
     */
    public function writeExport(ExportKey $key, string $file): void;

    /**
     * Įrašo sąskaitos PDF (D-459). Perrašyti galima tik tol, kol hašas neužrašytas: tai saugo InvoicePdf.
     *
     * @param  string  $file  vietinio failo kelias
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx)
     * @throws RuntimeException kai saugykla atsisako (4xx)
     */
    public function writeInvoice(InvoiceKey $key, string $file): void;

    /**
     * Fiziškai ištrina objektą (D-358, D-364). Kviečia TIK App\Services\TrashPurger (tikrina architektūros testas).
     * Objekto nebuvimas – ne klaida, todėl kartoti saugu.
     *
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar klysta (ryšys, 5xx)
     * @throws RuntimeException kai saugykla atsisako (4xx: nėra teisės trinti)
     */
    public function erase(string $key): void;
}
