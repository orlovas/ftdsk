<?php

namespace App\Storage;

/**
 * Antroji originalų kopija kitame tiekėjui (D-110, D-167): Hetzner Storage Box per SFTP. Vienintelis kelias prie jos
 * iš programos kodo (B-02, 0.4, 6 invariantas). Metodų, kurie trina ar perrašo objektą, čia nėra tyčia
 * (1 ir 2 invariantai). Raktas tas pats, kaip OriginalStore (5 invariantas).
 */
interface ArchiveStore
{
    /**
     * Įrašo originalo kopiją ir grąžina tik tada, kai kopijos SHA-256 sutampa su duotuoju (3 invariantas). Po sėkmės
     * objektas yra po galutiniu raktu; nesėkmės atveju po galutiniu raktu jo nėra. Jei objektas tokiu raktu jau yra,
     * jis neperrašomas: patikrinamas, ir sutapus grįžtama (užduotį galima kartoti po nutrūkimo).
     *
     * @param  resource  $source  vietinio failo rankenėlė, nuskaitoma nuo pradžios; ją uždaro iškvietėjas
     * @param  string  $sha256  originalo SHA-256 iš duomenų bazės (64 hex)
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako ar klysta: bandyti vėliau
     * @throws ArchiveMismatch kai kopijos arba jau esančio objekto SHA-256 nesutampa
     */
    public function put(string $key, $source, string $sha256): void;

    /**
     * Kopijos turinys srautu. Tik skaitymas.
     *
     * @return resource
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako, klysta arba objekto nėra
     */
    public function read(string $key);
}
