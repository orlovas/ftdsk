<?php

namespace App\Http\Middleware;

use App\Http\CurrentDevice;
use App\Models\Album;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maršrutai su {album}: albumas turi priklausyti prisijungusio įrenginio paskyrai.
 * Svetimas ar į šiukšlinę perkeltas albumas atrodo kaip neegzistuojantis.
 */
class EnsureAlbumOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $album = $request->route('album');

        if ($album instanceof Album && $album->account_id !== CurrentDevice::of($request)->account_id) {
            Log::warning('access.album_refused', ['account' => CurrentDevice::of($request)->account_id, 'album' => $album->id]);
        }

        abort_unless(
            $album instanceof Album
                && $album->account_id === CurrentDevice::of($request)->account_id
                && $album->trashed_at === null,
            404,
        );

        return $next($request);
    }
}
