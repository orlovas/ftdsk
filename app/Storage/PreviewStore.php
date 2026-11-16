<?php

namespace App\Storage;

/**
 * Peržiūrų (variantų) saugykla: Bunny, vietoje – aplankas. Vienintelis kelias prie jos iš programos kodo
 * (B-02, 0.4, 6 invariantas). Trynimo čia nėra tyčia (2 invariantas).
 */
interface PreviewStore
{
    /**
     * Įrašo variantą. Rakte yra turinio maiša (B-02, 0.2), todėl tas pats raktas visada reiškia tuos pačius baitus
     * ir pakartotinis įrašymas po nepavykusio bandymo nieko nekeičia (5 invariantas).
     *
     * @throws PreviewStoreUnavailable kai saugykla neatsako arba atmeta įrašą
     */
    public function put(string $key, string $contents, string $contentType): void;
}
