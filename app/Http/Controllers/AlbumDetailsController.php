<?php

namespace App\Http\Controllers;

use App\Models\Album;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fotografo ekranas: galerijos pavadinimas ir fotosesijos data (F1). Adreso dalis (slug) nesikeičia, todėl klientui
 * išsiųsta nuoroda veikia toliau (D-138). Savininką tikrina EnsureAlbumOwner.
 */
class AlbumDetailsController extends Controller
{
    public function edit(Album $album): View
    {
        return view('app.details', ['album' => $album]);
    }

    public function update(Request $request, Album $album): RedirectResponse
    {
        $valid = $request->validate(
            [
                'title' => ['required', 'string', 'max:'.Album::TITLE_LENGTH],
                'shot_on' => ['nullable', 'date_format:Y-m-d'],
            ],
            [
                'title.*' => __('ftdsk.albums.details.title_invalid', ['max' => Album::TITLE_LENGTH]),
                'shot_on.*' => __('ftdsk.albums.details.date_invalid'),
            ],
        );

        $album->title = $valid['title'];
        $album->shot_on = $valid['shot_on'] ?? null;
        $album->save();

        return redirect()->route('app.albums.details', ['album' => $album->id])->with('details_saved', true);
    }
}
