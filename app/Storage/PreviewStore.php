<?php

namespace App\Storage;

use InvalidArgumentException;

/**
 * Peržiūrų (variantų) saugykla: Bunny, vietoje – aplankas. Vienintelis kelias prie jos iš programos kodo
 * (B-02, 0.4, 6 invariantas). Vienintelis trinantis metodas – erasePhoto() (2 invarianto išimtis, D-364).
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

    /**
     * Visas varianto turinys. Naudoja web dydžio ZIP sudarymas (WS2) ir nuorodos paveikslas (ShareImages): variantai
     * nedideli, todėl grąžinami eilute.
     * Ar atėjo tie patys baitai, sprendžia kvietėjas (dydis ir turinio maiša iš rakto).
     *
     * @throws PreviewStoreUnavailable kai saugykla neatsako ar skaitymas nutrūko
     */
    public function read(string $key): string;

    /**
     * Viešas varianto adresas, kurį naršyklė atidaro tiesiogiai (D-140: peržiūros viešos, svečias per Bunny).
     * Kol nėra pasirašytų nuorodų (Q-067), kelią saugo tik neatspėjamas raktas.
     */
    public function url(string $key): string;

    /**
     * Fiziškai ištrina visus vienos nuotraukos variantus (D-358, D-364) – ir tuos, kurių eilučių duomenų bazėje nėra:
     * apdorojimas failus įrašo anksčiau už eilutes, todėl trinant pagal eilutes likčių liktų. Kviečia TIK
     * App\Services\TrashPurger (tikrina architektūros testas). Nieko neradus – ne klaida. Pull zonos talpykla failą
     * gali rodyti dar iki savo galiojimo pabaigos.
     *
     * @throws PreviewStoreUnavailable kai saugykla neatsako ar klysta
     * @throws InvalidArgumentException kai tai ne nuotraukos identifikatoriai
     */
    public function erasePhoto(string $albumId, string $photoId): void;
}
