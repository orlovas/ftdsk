<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\SharePanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Atsisiuntimo PIN prieigos ekrane (D-446…D-449): fotografas įrašo savo keturis skaitmenis, paima atsitiktinius arba PIN
 * išjungia. Forma atskira nuo prieigos režimo, todėl režimo keitimas PIN neliečia. PIN fotografas mato: jį reikia
 * persiųsti klientui, todėl saugomas užšifruotas, ne maiša. Ką PIN uždaro svečiui, sprendžia GalleryAccess.
 */
class AlbumPinController extends Controller
{
    public function update(Request $request, Album $album, SharePanel $panel): RedirectResponse|JsonResponse
    {
        $digits = (int) config('ftdsk.download_pin.digits');

        $validated = $request->validate([
            'action' => ['required', Rule::in(['save', 'random', 'off'])],
            // Tik ASCII skaitmenys: „digits“ taisyklė skaičiuoja tą patį, bet pradžios nuliai turi likti tekstu.
            'pin' => ['exclude_unless:action,save', 'required', 'string', 'digits:'.$digits],
        ], [
            'action.*' => __('pin.invalid', ['digits' => $digits]),
            'pin.*' => __('pin.invalid', ['digits' => $digits]),
        ]);

        $album->download_pin_encrypted = match ($validated['action']) {
            'off' => null,
            'random' => self::random($digits),
            default => $validated['pin'],
        };
        // Lange „Bendrinti“ šių dviejų nuostatų nėra, todėl jo užklausa jų neliečia: atidarytas senas puslapis
        // negali atšaukti to, kas nuo tada pakeista prieigos ekrane.
        if (! $request->wantsJson()) {
            $album->pin_singles_free = $request->boolean('pin_singles_free');
            $album->pin_web_free = $request->boolean('pin_web_free');
        }
        $album->save();

        // Lange „Bendrinti“ naujus skaitmenis parenka naršyklė ir siunčia „save“, todėl PIN atgal negrąžinamas.
        if ($request->wantsJson()) {
            return response()->json($panel->of($album));
        }

        return redirect()->route('app.albums.access', ['album' => $album->id])->with('pin_saved', true);
    }

    private static function random(int $digits): string
    {
        return str_pad((string) random_int(0, 10 ** $digits - 1), $digits, '0', STR_PAD_LEFT);
    }
}
