<?php

namespace Tests\Support;

/**
 * D-331 (LOC5): ieško lietuviško teksto ten, kur turi būti anglų kalba. Tikrinamos lietuviškos raidės ir kelios
 * lietuviškos žodžių šaknys; bandymo duomenyse diakritikų nėra, todėl radinys – neišverstas arba įrašytas tekstas.
 */
trait LithuanianLeftovers
{
    /** @var list<string> */
    private const array LT_MARKERS = [
        'galerij', 'nuotrauk', 'nuorod', 'paskyr', 'prisijung', 'albumai', 'profilis', 'keliama', 'apdorojama',
        'atkurti', 'prieiga', 'pavadinimas', 'naujas albumas', 'laišk', 'įrenginy', 'išsaugo', 'tavo ',
    ];

    /**
     * @return list<string> kas rasta (tuščias – lietuviško teksto nėra)
     */
    protected function lithuanianLeftovers(string $content): array
    {
        $text = (string) preg_replace('~<(style|script)\b[^>]*>.*?</\1>~is', '', $content);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $found = [];

        if (preg_match_all('/[ąčęėįšųūžĄČĘĖĮŠŲŪŽ]/u', $text, $letters) > 0) {
            $found[] = 'letters: '.implode('', array_unique($letters[0]));
        }

        $lower = mb_strtolower($text);
        foreach (self::LT_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                $found[] = 'word: '.$marker;
            }
        }

        return $found;
    }
}
