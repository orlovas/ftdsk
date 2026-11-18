<?php

/*
 * Sugeneruoja bandomąsias nuotraukas naršyklės testui (PR 2 įkėlimas ir PR 3 apdorojimas).
 * Tikrų nuotraukų čia nėra ir būti negali: tai spalvoti gradientai su triukšmu, kad JPEG svertų kaip kadras.
 *
 *   docker compose exec -T app php tests/browser/make-photos.php [aplankas] [plotis] [aukštis]
 *
 * Numatyta: tests/browser/photos, 6000 × 4000 (24 Mpx, apie 5 MB), šeši skirtingi JPEG.
 */

require __DIR__.'/../../vendor/autoload.php';

use Tests\Support\SyntheticImages as Images;

$dir = $argv[1] ?? __DIR__.'/photos';
$width = (int) ($argv[2] ?? 6000);
$height = (int) ($argv[3] ?? 4000);

if (! is_dir($dir) && ! mkdir($dir, 0775, true)) {
    fwrite(STDERR, "Cannot create $dir\n");
    exit(1);
}

for ($seed = 1; $seed <= 6; $seed++) {
    file_put_contents("$dir/jpeg-$seed.jpg", Images::jpeg(Images::photo($width, $height, $seed), 88));
}

// Maži kadrai (apie pusę megabaito): perkrovimo ir ryšio dingimo bandymams, kur reikia daug greitai keliamų, bet tikrų nuotraukų.
for ($seed = 1; $seed <= 4; $seed++) {
    file_put_contents("$dir/small-$seed.jpg", Images::jpeg(Images::photo(1800, 1400, 20 + $seed), 88));
}

// Kiti tipai, kuriuos fotografai kelia: PNG, 16 bitų TIFF ir HEIC.
$frame = Images::photo(1600, 1066, 7);
file_put_contents("$dir/png.png", Images::png($frame));
file_put_contents("$dir/tiff.tif", Images::tiff16($frame));
file_put_contents("$dir/heic.heic", Images::heic($frame));

// Sugadinti failai: nukirstas JPEG (parašas geras, dekoduoti negalima) ir atsitiktiniai baitai su .jpg plėtiniu.
file_put_contents("$dir/broken.jpg", Images::truncated(Images::jpeg(Images::photo(1600, 1066, 8), 88)));
file_put_contents("$dir/garbage.jpg", random_bytes(200_000));

foreach (glob("$dir/*") ?: [] as $file) {
    printf("%s %d\n", basename($file), filesize($file));
}
