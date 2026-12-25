<?php

namespace App\Support;

/**
 * Fotografo rekomendacija: nuoroda /r/{vardas} ir parametras „ref“. Kodas – fotografo adreso dalis; keliauja tik adresu ir
 * formos laukeliu, į slapukus ir sesiją atskirai nerašomas. Ar toks fotografas yra, klausiama tik kuriant paskyrą.
 */
final class Referral
{
    /** Tinkama adreso dalis arba null: visa kita tyliai atmetama, registracijai tai netrukdo. */
    public static function code(mixed $value): ?string
    {
        return is_string($value) && SlugPolicy::violation($value) === null ? $value : null;
    }

    /** Nuoroda, kurią fotografas perduoda kolegoms: trumpajame domene (kai domenas vienas – jame). */
    public static function link(string $slug): string
    {
        return Subdomains::rootUrl('r/'.$slug);
    }
}
