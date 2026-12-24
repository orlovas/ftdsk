<?php

namespace App\Processing;

/**
 * Galerijos nuorodos paveikslas (og:image) iš „view“ varianto baitų. Sąsaja – kad eilės ir komandos testams
 * nereikėtų libvips.
 */
interface ShareRenderer
{
    /**
     * @param  string|null  $label  null – aiškus viršelis; kelias iki permatomo užrašo – sulietas ir patamsintas su juo
     * @return string JPEG be metaduomenų
     */
    public function render(string $view, ?string $label): string;
}
