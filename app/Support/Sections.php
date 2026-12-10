<?php

namespace App\Support;

use Collator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Galerijos skyriai iš poaplankių (F5): skyrius – pirmas original_name aplankas. Nuotraukos be aplanko eina pirmos,
 * be antraštės. Skyriai eina fotografo nustatyta tvarka (albums.section_order), o į ją neįrašyti – po jų, pagal
 * vardą natūralia tvarka („2 diena“ prieš „10 diena“). Nuotraukų tvarka skyriuje nesikeičia. ZIP tvarkos tai neliečia (D-369).
 */
final class Sections
{
    public static function of(string $originalName): string
    {
        $slash = strpos($originalName, '/');

        return $slash === false ? '' : substr($originalName, 0, $slash);
    }

    /**
     * @template T of array{section: string}
     *
     * @param  Collection<int, T>  $items
     * @param  list<string>  $order  fotografo skyrių tvarka
     * @return Collection<int, T> tie patys įrašai skyrių tvarka
     */
    public static function sort(Collection $items, array $order = []): Collection
    {
        $rank = array_flip($order);
        $key = fn (string $name): array => [$name !== '', ! isset($rank[$name]), $rank[$name] ?? 0];

        // Lietuviška abėcėlė („Šventė“ prieš „Vakarą“), skaičiai – pagal reikšmę.
        $collator = new Collator('lt_LT');
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);

        // Rikiavimas PHP yra stabilus, todėl skyriaus viduje lieka paduota tvarka.
        return $items->sort(fn (array $a, array $b) => ($key($a['section']) <=> $key($b['section']))
            ?: (int) $collator->compare($a['section'], $b['section'])
            ?: strcmp($a['section'], $b['section']))->values();
    }

    /**
     * Skyrių antraščių inkarai: „s-ceremonija“. Vienodai sutrumpėjantys ar nesutrumpėjantys vardai gauna numerį.
     *
     * @template T of array{section: string}
     *
     * @param  Collection<int, T>  $items
     * @return array<array-key, string> skyriaus vardas => inkaras; įrašų be aplanko čia nėra
     */
    public static function anchors(Collection $items): array
    {
        $anchors = [];

        foreach ($items->map(fn (array $item) => $item['section'])->uniqueStrict()->reject(fn (string $name) => $name === '')->values() as $index => $name) {
            $anchor = 's-'.Str::slug($name);
            $anchors[$name] = $anchor === 's-' || in_array($anchor, $anchors, true) ? 's-'.($index + 1).'-'.Str::slug($name) : $anchor;
        }

        return $anchors;
    }
}
