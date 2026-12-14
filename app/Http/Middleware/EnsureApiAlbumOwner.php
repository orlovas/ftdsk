<?php

namespace App\Http\Middleware;

use App\Http\CurrentApiToken;
use App\Models\Album;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API maršrutai su {album}: tik tokeno paskyros albumai. Svetimo ar šiukšlinėje esančio „nėra“, kaip kabinete
 * (EnsureAlbumOwner).
 */
final class EnsureApiAlbumOwner
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $album = $request->route('album');

        abort_unless(
            $album instanceof Album
                && $album->account_id === CurrentApiToken::of($request)->account_id
                && $album->trashed_at === null,
            404,
        );

        return $next($request);
    }
}
