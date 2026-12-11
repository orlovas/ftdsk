<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Support\PhotoOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fotografo ekranas: kokia tvarka svečias mato nuotraukas (D-367). Savininką tikrina EnsureAlbumOwner.
 */
class AlbumOrderController extends Controller
{
    public function edit(Album $album): View
    {
        return view('app.order', ['album' => $album, 'modes' => PhotoOrder::MODES]);
    }

    public function update(Request $request, Album $album): RedirectResponse
    {
        $invalid = __('ftdsk.albums.order.invalid');
        $data = $request->validate(['mode' => ['required', 'string', Rule::in(PhotoOrder::MODES)]], ['mode.*' => $invalid]);

        $album->sort_mode = $data['mode'];
        $album->save();

        return redirect()->route('app.albums.order', ['album' => $album->id])->with('order_saved', true);
    }
}
