<?php

namespace App\Http\Controllers\Api;

use App\Enums\PhotoStatus;
use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Guest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Svečių atranka įskiepiui (D-427, D-444): ir pateikti, ir dar pildomi sąrašai. Rodoma tas pats, ką fotografas mato puslapyje
 * „Svečiai“ (F6): be ištrintų ir nepavykusių apdoroti nuotraukų.
 */
class SelectionController extends Controller
{
    public function index(Album $album): JsonResponse
    {
        // Nuotraukos skaitomos vieną kartą, o širdelės – tik id poromis: šimtų svečių sąrašai netilptų į atmintį modeliais.
        $photos = $album->photos()->whereNull('deleted_at')->whereIn('status', PhotoStatus::stored())
            ->orderBy('uploaded_seq')->pluck('original_name', 'id')
            ->map(fn (string $name, string $id): array => ['id' => $id, 'name' => $name])->all();
        $marked = [];

        foreach (DB::table('guest_marks')->join('photos', 'photos.id', '=', 'guest_marks.photo_id')
            ->where('photos.album_id', $album->id)->orderBy('photos.uploaded_seq')
            ->select(['guest_marks.guest_id', 'guest_marks.photo_id'])->cursor() as $mark) {
            if (isset($photos[$mark->photo_id])) {
                $marked[$mark->guest_id][] = $photos[$mark->photo_id];
            }
        }

        return response()->json([
            'selections' => $album->guests()->orderBy('created_at')->orderBy('id')->get()->map(fn (Guest $guest): array => [
                'guest_id' => $guest->id,
                'email' => $guest->email,
                'submitted_at' => $guest->submitted_at?->toIso8601String(),
                'limit' => $guest->pick_limit,
                'photos' => $marked[$guest->id] ?? [],
            ]),
        ]);
    }
}
