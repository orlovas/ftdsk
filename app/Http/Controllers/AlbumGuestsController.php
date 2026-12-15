<?php

namespace App\Http\Controllers;

use App\Enums\GuestEmailAsk;
use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Guest;
use App\Services\GuestMarks;
use App\Support\AccountEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fotografo puslapis „Svečiai“ (D-282, F1, F2, F6). Albumo savininką tikrina EnsureAlbumOwner, o svečias visada
 * ieškomas tik šiame albume: svetimas id – 404.
 */
class AlbumGuestsController extends Controller
{
    public function index(Album $album): View
    {
        $marked = $this->marked($album);
        $guests = $album->guests()->orderBy('created_at')->orderBy('id')->get();

        return view('app.guests', [
            'album' => $album,
            'guests' => $guests->map(fn (Guest $guest): array => [
                'guest' => $guest,
                ...$marked[$guest->id] ?? ['names' => '', 'count' => 0, 'deleted' => 0],
            ]),
            'maxLimit' => (int) config('ftdsk.favorites.max_pick_limit'),
        ]);
    }

    /**
     * Svečių širdelės: failų vardai (be aplankų – pagal juos fotografas ieško savo kataloge), kiek galioja ir kiek
     * ištrinta. Eilutės po vieną, ne modeliai: šimtų svečių širdelės netilptų į atmintį. Skaičiuojama taip pat kaip
     * svečiui ir laiške – nepavykęs apdoroti failas neįeina.
     *
     * @return array<string, array{names: string, count: int, deleted: int}>
     */
    private function marked(Album $album): array
    {
        $rows = DB::table('guest_marks')->join('photos', 'photos.id', '=', 'guest_marks.photo_id')
            ->whereIn('guest_marks.guest_id', $album->guests()->select('id'))
            ->where(fn (Builder $query) => $query->whereNotNull('photos.deleted_at')
                ->orWhereIn('photos.status', PhotoStatus::stored()))
            ->orderBy('photos.uploaded_seq')
            ->select(['guest_marks.guest_id', 'photos.original_name', 'photos.deleted_at'])
            ->cursor();

        $marked = [];

        foreach ($rows as $row) {
            $marked[$row->guest_id] ??= ['names' => '', 'count' => 0, 'deleted' => 0];

            if ($row->deleted_at !== null) {
                $marked[$row->guest_id]['deleted']++;

                continue;
            }

            $marked[$row->guest_id]['names'] .= ($marked[$row->guest_id]['count']++ === 0 ? '' : ', ').basename($row->original_name);
        }

        return $marked;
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
            ...AccountEmail::messages(),
            'pick_limit.*' => __('guests.invalid_limit', ['max' => (int) config('ftdsk.favorites.max_pick_limit')]),
            'instruction.*' => __('guests.invalid_instruction', ['max' => Guest::INSTRUCTION_LENGTH]),
        ]);

        // Dvigubas paspaudimas ar tuo pat metu prisistatęs tuo adresu svečias – ta pati eilutė, ne klaida.
        $guest = $album->guests()->createOrFirst(['email' => $data['email']]);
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
