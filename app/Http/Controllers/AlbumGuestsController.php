<?php

namespace App\Http\Controllers;

use App\Enums\GuestEmailAsk;
use App\Models\Account;
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use App\Services\GuestMarks;
use App\Support\AccountEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fotografo puslapis „Svečiai“ (D-282, F1, F2, F6). Albumo savininką tikrina EnsureAlbumOwner, o svečias visada
 * ieškomas tik šiame albume: svetimas id – 404.
 */
class AlbumGuestsController extends Controller
{
    public function index(Album $album): View
    {
        $guests = $album->guests()->with(['marked' => fn ($query) => $query->orderBy('photos.uploaded_seq')])
            ->orderBy('created_at')->orderBy('id')->get();

        return view('app.guests', [
            'album' => $album,
            'guests' => $guests->map(function (Guest $guest): array {
                [$kept, $deleted] = $guest->marked->partition(fn (Photo $photo): bool => $photo->deleted_at === null);

                return [
                    'guest' => $guest,
                    // Tik failų vardai, be aplankų: pagal juos fotografas ieško nuotraukų savo kataloge.
                    'names' => $kept->map(fn (Photo $photo): string => basename($photo->original_name))->implode(', '),
                    'count' => $kept->count(),
                    'deleted' => $deleted->count(),
                ];
            }),
            'maxLimit' => (int) config('ftdsk.favorites.max_pick_limit'),
        ]);
    }

    /** Atrankos prašymas adresui: N ir pastaba. Toks adresas jau yra – keičiamas jo sąrašas (F1). */
    public function store(Request $request, Album $album): RedirectResponse
    {
        $request->merge(['email' => Account::normalizeEmail($request->input('email'))]);

        $data = $request->validate([
            'email' => AccountEmail::rules(),
            'pick_limit' => ['required', 'integer', 'min:1', 'max:'.(int) config('ftdsk.favorites.max_pick_limit')],
            'instruction' => ['nullable', 'string', 'max:'.Guest::INSTRUCTION_LENGTH],
        ], [
            'email.*' => __('guests.invalid_email'),
            'pick_limit.*' => __('guests.invalid_limit', ['max' => (int) config('ftdsk.favorites.max_pick_limit')]),
            'instruction.*' => __('guests.invalid_instruction', ['max' => Guest::INSTRUCTION_LENGTH]),
        ]);

        $guest = $album->guests()->firstOrNew(['email' => $data['email']]);
        $guest->forceFill(['pick_limit' => (int) $data['pick_limit'], 'instruction' => $data['instruction'] ?? null])->save();

        return $this->back($album);
    }

    public function ask(Request $request, Album $album): RedirectResponse
    {
        $data = $request->validate(['ask' => ['required', Rule::enum(GuestEmailAsk::class)]]);
        $album->forceFill(['guest_email_ask' => $data['ask']])->save();

        return $this->back($album);
    }

    public function reopen(Album $album, string $guest, GuestMarks $marks): RedirectResponse
    {
        $marks->reopen($album->guests()->findOrFail($guest));

        return $this->back($album);
    }

    /** Kartu ištrinamos jo širdelės ir atsisiuntimų žurnalas (išoriniai raktai). */
    public function destroy(Album $album, string $guest): RedirectResponse
    {
        $album->guests()->findOrFail($guest)->delete();

        return $this->back($album);
    }

    private function back(Album $album): RedirectResponse
    {
        return redirect()->route('app.albums.guests', ['album' => $album->id])->with('guests_saved', true);
    }
}
