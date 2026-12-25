<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Rules\PhotographerSlug;
use App\Services\SlugChanger;
use App\Support\GalleryLinks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fotografo adreso dalies keitimas kabinete (D-346). Forma rodoma visada; kol yra paskelbta galerija, ji tik rodo
 * adresą ir paaiškina, kodėl jo keisti nebegalima.
 */
class SlugController extends Controller
{
    public function edit(Request $request): View
    {
        $account = CurrentDevice::of($request)->account;

        return view('app.slug', [
            'account' => $account,
            'locked' => SlugChanger::isLocked($account),
            'example' => GalleryLinks::writtenExample(__('ftdsk.slug.placeholder')),
            'current' => $account->slug === null ? '' : GalleryLinks::written($account->slug),
        ]);
    }

    public function update(Request $request, SlugChanger $changer): RedirectResponse
    {
        $account = CurrentDevice::of($request)->account;

        // Didžiosios raidės tyliai paverčiamos mažosiomis: adreso dalis visada mažosiomis.
        $input = $request->input('slug');
        $slug = is_string($input) ? strtolower(trim($input)) : '';

        Validator::make(['slug' => $slug], [
            'slug' => [new PhotographerSlug, Rule::unique('accounts', 'slug')->ignore($account->id)],
        ], ['slug.unique' => __('ftdsk.slug.taken')])->validate();

        $changer->change($account, $slug, $request);

        return redirect()->route('app.slug')->with('slug_saved', true);
    }
}
