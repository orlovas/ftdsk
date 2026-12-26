<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\AlbumScreen;
use App\Services\AlbumSections;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Pažymėtų nuotraukų perkėlimas į kitą skyrių albumo ekrane (album-select.js) ir jo „Atkurti“. Kas buvo iki perkėlimo,
 * naršyklė gauna užšifruota ir grąžina nepakeista, todėl serveris nieko nesaugo. Savininką tikrina EnsureAlbumOwner.
 */
class AlbumPhotoSectionController extends Controller
{
    /** „section“ tuščias – be skyriaus; nežinomas vardas – naujas skyrius. */
    public function update(Request $request, Album $album, AlbumSections $sections, AlbumScreen $screen): JsonResponse
    {
        $none = __('ftdsk.albums.photos.none_selected');
        $data = $request->validate([
            'photos' => ['required', 'array', 'max:'.(int) config('ftdsk.upload.max_plan_files')],
            'photos.*' => ['string', 'ulid', 'distinct'],
            'section' => ['present', 'nullable', 'string', 'max:'.AlbumSections::FOLDER_LENGTH],
        ], ['photos.*' => $none, 'section.*' => $this->invalidName()]);
        $to = (string) $data['section'];

        // Esamas aplankas gali vadintis bet kaip, naujas skyrius – tik pagal taisykles.
        if ($to !== '' && ! in_array($to, $sections->names($album), true)) {
            $request->validate(['section' => AlbumSections::nameRules()], ['section.*' => $this->invalidName()]);
        }

        $before = $sections->move($album, array_values($data['photos']), $to);

        if ($before === null) {
            throw ValidationException::withMessages(['photos' => $none]);
        }

        return response()->json([
            'moved' => count($before['sections']),
            'undo' => $before['sections'] === [] ? null : Crypt::encryptString(json_encode([
                'album' => $album->id,
                // Pasiūlymas rodomas undo_seconds; dvigubai – lėtam tinklui ir vienam pakartojimui.
                'until' => now()->addSeconds(2 * (int) config('ftdsk.album_screen.undo_seconds'))->getTimestamp(),
            ] + $before, JSON_THROW_ON_ERROR)),
        ] + $screen->numbers($album));
    }

    public function undo(Request $request, Album $album, AlbumSections $sections, AlbumScreen $screen): JsonResponse
    {
        $data = $request->validate(['undo' => ['required', 'string']]);

        try {
            $before = json_decode(Crypt::decryptString($data['undo']), true);
        } catch (DecryptException) {
            abort(422);
        }

        abort_unless(is_array($before) && ($before['album'] ?? null) === $album->id && ($before['until'] ?? 0) >= now()->getTimestamp(), 422);
        $sections->moveBack($album, $before);

        return response()->json($screen->numbers($album));
    }

    private function invalidName(): string
    {
        return __('ftdsk.albums.screen.section_invalid', ['max' => AlbumSections::NAME_LENGTH]);
    }
}
