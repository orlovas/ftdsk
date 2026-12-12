<?php

namespace App\Uploads;

/**
 * RAW failo vardas: numeris, kai vardas užimtas, ir .xmp pora su savo kadru. Naudoja priėmimas (RawIntake) ir
 * atkūrimas iš šiukšlinės (RawTransitions).
 */
final class RawName
{
    /**
     * „IMG.CR3“, 2 → „IMG [2].CR3“, „IMG.CR3.xmp“ → „IMG [2].CR3.xmp“; 1 – vardas be pakeitimų.
     * Laužtiniai skliaustai: „(2)“ sistemos deda pačios, ir vardai susimaišytų.
     */
    public static function numbered(string $name, int $number): string
    {
        if ($number < 2) {
            return $name;
        }

        $stem = self::stem($name);

        return $stem.' ['.$number.']'.substr($name, strlen($stem));
    }

    /** Vardas be plėtinio („IMG.CR3.xmp“ – be abiejų): tą patį turintys failai priklauso vienam kadrui. */
    public static function stem(string $name): string
    {
        $stem = (string) preg_replace('/\.[^.\/]*$/u', '', $name);

        if (self::isSidecar($name) && preg_match('/\.('.implode('|', (array) config('ftdsk.raw.extensions')).')$/iu', $stem) === 1) {
            return (string) preg_replace('/\.[^.\/]*$/u', '', $stem);
        }

        return $stem;
    }

    public static function isSidecar(string $name): bool
    {
        return in_array(mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)), (array) config('ftdsk.raw.sidecar_extensions'), true);
    }
}
