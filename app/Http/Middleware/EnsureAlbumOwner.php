<?php

namespace App\Http\Middleware;

use App\Http\CurrentDevice;
use App\Models\Album;
use Closure;
use Illuminate\Http\Request;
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

        abort_unless(
            $album instanceof Album
                && $album->account_id === CurrentDevice::of($request)->account_id
                && $album->trashed_at === null,
            404,
        );

        return $next($request);
    }
}
