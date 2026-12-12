<?php

namespace App\Support;

/**
 * Viskas, ko reikia public/js/raw-download.js: jokių tekstų ar skaičių pačiame scenarijuje. Tą patį scenarijų naudoja
 * fotografas ir svečias, skiriasi tik adresai.
 */
final class RawDownloadScreen
{
    /**
     * @param  string  $files  sąrašo adresas
     * @param  string  $download  vieno failo adresas su „__RAW__“
     * @return array<string, mixed>
     */
    public static function config(string $files, string $download): array
    {
        return [
            'locale' => app()->getLocale(),
            'urls' => ['files' => $files, 'download' => $download],
            'retryDelaysSeconds' => config('ftdsk.upload.retry_delays_seconds'),
            'stallSeconds' => (int) config('ftdsk.raw.download_stall_seconds'),
            'texts' => __('ftdsk.gallery.raw'),
        ];
    }
}
