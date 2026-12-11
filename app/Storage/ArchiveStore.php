<?php

namespace App\Storage;

use InvalidArgumentException;

/**
 * Antroji originalų kopija kitame tiekėjui (D-110, D-167): Hetzner Storage Box per SFTP. Vienintelis kelias prie jos
 * iš programos kodo (B-02, 0.4, 6 invariantas). Perrašančių metodų čia nėra tyčia
 * (1 invariantas); vienintelis trinantis – erase() (2 invarianto išimtis, D-364). Originalo raktas tas pats, kaip OriginalStore (5 invariantas). Čia pat, po „db/“, guli ir
 * užšifruotos duomenų bazės iškrovos (D-147), o po „env/“ – užšifruotos serverio .env kopijos (D-051).
 */
interface ArchiveStore
{
    /**
     * Įrašo originalo kopiją ir grąžina tik tada, kai kopijos SHA-256 sutampa su duotuoju (3 invariantas). Po galutiniu
     * raktu atsiranda tik patikrintas turinys; nesėkmės atveju po galutiniu raktu naujo objekto nėra. Jei objektas
     * tokiu raktu jau yra, jis neperrašomas: patikrinamas, ir sutapus grįžtama (užduotį galima kartoti po nutrūkimo).
     * Du vienu metu vykstantys kvietimai tam pačiam raktui nekenkia vienas kitam: laikini vardai skirtingi, o galutinį
     * raktą užima tik toks pat patikrintas turinys.
     *
     * @param  resource  $source  vietinio failo rankenėlė; realizacija ją atsuka į pradžią, nesvarbu, kur rodyklė buvo; ją uždaro iškvietėjas
     * @param  string  $sha256  originalo SHA-256 iš duomenų bazės (64 hex)
     *
     * @throws InvalidArgumentException kai $sha256 ne 64 hex ženklai arba $source negalima atsukti į pradžią
     * @throws ArchiveStoreUnavailable kai saugykla neatsako ar klysta: bandyti vėliau
     * @throws ArchiveMismatch kai kopijos arba jau esančio objekto SHA-256 nesutampa
     */
    public function put(string $key, $source, string $sha256): void;

    /**
     * Ar kopija po galutiniu raktu yra.
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako ar klysta
     */
    public function exists(string $key): bool;

    /**
     * Failai viename kataloge (be pakatalogių ir be *.part), surikiuoti pagal vardą. Katalogo nėra – tuščias sąrašas.
     * Tik skaitymas.
     *
     * @return list<string> raktai nuo saugyklos šaknies
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako ar klysta
     */
    public function files(string $directory): array;

    /**
     * Nebaigtų bandymų laikini failai (*.part), likę saugykloje. Tik sąrašas: nieko netrina ir nekeičia (Q-077).
     * Tarp jų gali būti ir šiuo metu rašomas.
     *
     * @param  string  $directory  tik šiame kataloge ir jo pakatalogiuose; tuščia – visa saugykla. Dar nesukurtas katalogas – tuščias sąrašas
     *
     * @return list<array{path: string, bytes: int|null, modified: int|null}> kelias nuo saugyklos šaknies, dydis baitais, pakeitimo laikas (Unix)
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako, klysta ar kurio nors katalogo neperskaito
     */
    public function partialFiles(string $directory = ''): array;

    /**
     * Kopijos turinys: srautas, bet adapteris pirma parsisiunčia visą failą į laikiną vietą (>2 MB – į disko failą). Tik skaitymas. Objekto nebuvimas čia nėra atskiras atvejis: jį atskirti padeda exists().
     *
     * @return resource
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako, klysta arba objekto nėra
     */
    public function read(string $key);

    /**
     * Fiziškai ištrina kopiją ir to paties rakto nebaigtus *.part failus (D-358, D-364). Kviečia TIK
     * App\Services\TrashPurger (tikrina architektūros testas). Objekto nebuvimas – ne klaida.
     *
     * @throws ArchiveStoreUnavailable kai saugykla neatsako ar klysta
     */
    public function erase(string $key): void;
}
