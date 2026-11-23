<?php

namespace App\Http\Controllers;

use App\Storage\FolderPreviewStore;
use App\Storage\PreviewStore;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Peržiūros iš aplanko: tik vietinei aplinkai (PREVIEWS_DRIVER=folder), kur nėra Bunny. Maršrutas registruojamas
 * tik su šiuo tvarkytuvu (routes/web.php). Kelias prasideda „_“, o fotografo adrese toks simbolis neleidžiamas,
 * todėl su galerijos adresu susidurti negali.
 */
class LocalPreviewController extends Controller
{
    public function show(string $key): BinaryFileResponse
    {
        $store = app(PreviewStore::class);
        $path = $store instanceof FolderPreviewStore ? $store->pathOf($key) : null;

        abort_if($path === null, 404);

        // Raktas turi turinio maišą, todėl turinys nekinta: galima laikyti ilgai.
        return response()->file($path, ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
