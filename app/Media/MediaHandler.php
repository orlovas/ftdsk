<?php

namespace App\Media;

use App\Processing\RenderedImage;

/**
 * Vieno medijos tipo (config ftdsk.media.types.<kind>.handler) apdorojimas: ar failas toks, ir variantai iš jo.
 * Visa kita – įkėlimas, ZIP, saugyklos – tipo nežino (MED1).
 */
interface MediaHandler
{
    /**
     * Kiek pirmųjų failo baitų reikia `recognises`.
     *
     * @return int<0, max>
     */
    public function headBytes(): int;

    /**
     * Ar failas pagal pirmuosius baitus (ne pagal vardą) yra šio tipo.
     */
    public function recognises(string $head): bool;

    /**
     * Originalas → variantai. Originalas čia tik skaitomas.
     *
     * @param  list<string>|null  $only  tik šie variantai (PreviewBackfill); null – visi
     */
    public function render(string $path, ?array $only = null): RenderedImage;
}
