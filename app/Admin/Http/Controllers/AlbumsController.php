<?php

namespace App\Admin\Http\Controllers;

use App\Admin\AlbumTable;
use App\Admin\PageSize;
use Illuminate\Contracts\View\View;

/**
 * C2: albumų sąrašas administravimui (ADR-B17, D-198). Tik skaito. Kolonėlės ir skaičiai – AlbumTable,
 * tie patys kaip fotografo kabinete. Naujausi viršuje, po 50 eilučių.
 */
class AlbumsController
{
    public function __invoke(): View
    {
        $albums = AlbumTable::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);

        return view('admin.albums', [
            'columns' => AlbumTable::columns(),
            'rows' => AlbumTable::rows($albums),
            'paginator' => $albums,
        ]);
    }
}
