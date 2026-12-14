<?php

namespace App\Http\Controllers\Api;

use App\Enums\PhotoStatus;
use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Album;
use App\Services\ManualOrder;
use App\Services\PhotoTransitions;
use App\Support\PhotoOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhotoController extends Controller
{
    /**
     * Nurodytos nuotraukos eina pradžioje šia tvarka, kitos – po jų, kaip buvo. Tinka visam albumui ir vienam skyriui.
     */
    public function order(Request $request, Album $album, ManualOrder $manual): JsonResponse
    {
        $data = $request->validate([
            'photo_ids' => ['required', 'array'],
            'photo_ids.*' => ['string', 'ulid', 'distinct'],
        ]);
        $listed = collect(array_values($data['photo_ids']));

        $ordered = DB::transaction(function () use ($album, $listed, $manual) {
            Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $photos = $album->photos()->whereNull('deleted_at')->whereNotIn('status', [PhotoStatus::Failed, PhotoStatus::Rejected])->get();
            $current = PhotoOrder::sort($photos, $album->sort_mode)->pluck('id');

            if ($listed->diff($current)->isNotEmpty()) {
                throw new ApiError('invalid_request', 422);
            }

            $ordered = $listed->concat($current->diff($listed))->values();
            $manual->save($album, $ordered);

            return $ordered;
        });

        return response()->json(['photo_ids' => $ordered]);
    }

    /** Į ftdsk šiukšlinę, kaip kabinete (F2): originalas saugykloje lieka. */
    public function destroy(Album $album, string $photo, PhotoTransitions $transitions): JsonResponse
    {
        abort_unless($album->photos()->whereKey($photo)->exists(), 404);

        return response()->json(['deleted' => $transitions->delete($album, [$photo]) === 1]);
    }
}
