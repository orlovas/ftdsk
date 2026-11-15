<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class AlbumController extends Controller
{
    /**
     * Albumų sąrašas. PR 1 – tik tuščia būsena; albumai atsiras su įkėlimu (PR 2).
     */
    public function index(): View
    {
        return view('app.albums');
    }
}
