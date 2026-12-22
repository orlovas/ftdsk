<?php

namespace App\Http\Controllers\Api;

use App\Enums\PhotoStatus;
use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Guest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Svečių atranka įskiepiui (D-427, D-444): ir pateikti, ir dar pildomi sąrašai. Nuotraukos – kaip puslapyje „Svečiai“
 * (F6): be ištrintų ir nepavykusių apdoroti.
 */
class SelectionController extends Controller
{
    public function index(Album $album): JsonResponse
    {
        $photos = [];
        $marked = [];

        // Viena užklausa: tarp dviejų pakeistas failas dingtų iš atrankos. Šimtų svečių sąrašams užtenka atminties, nes tos pačios
        // nuotraukos masyvas visiems bendras.
        foreach (DB::table('guest_marks')->join('photos', 'photos.id', '=', 'guest_marks.photo_id')
            ->whereIn('guest_marks.guest_id', $album->guests()->select('id'))
            ->whereNull('photos.deleted_at')->whereIn('photos.status', PhotoStatus::stored())
            ->orderBy('photos.uploaded_seq')
            ->select(['guest_marks.guest_id', 'photos.id', 'photos.original_name'])->cursor() as $mark) {
            $marked[$mark->guest_id][] = $photos[$mark->id] ??= ['id' => $mark->id, 'name' => $mark->original_name];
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
