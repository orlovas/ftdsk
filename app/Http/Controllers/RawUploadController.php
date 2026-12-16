<?php

namespace App\Http\Controllers;

use App\Exceptions\AlbumBlocked;
use App\Exceptions\QuotaExceeded;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\RawIntake;
use App\Services\RawTransitions;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Support\Limits;
use App\Uploads\DeclaredFile;
use App\Uploads\RawVerdict;
use App\Uploads\StoredContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;

/**
 * RAW įkėlimo užklausos. Failų baitai per programą neina (4 invariantas). Tik ftdsk+.
 */
class RawUploadController extends Controller
{
    public function plan(Request $request, Album $album, RawIntake $intake): JsonResponse
    {
        $this->requireRaw($album);

        try {
            $plan = $intake->plan($album, DeclaredFile::listFrom($request->input('files'), (int) config('ftdsk.upload.max_plan_files')));
        } catch (AlbumBlocked) {
            abort(403, __('ftdsk.blocked.upload_forbidden'));
        }

        return response()->json([
            'files' => array_map(fn (RawVerdict $verdict) => $this->verdictJson($verdict), $plan['verdicts']),
            'quota' => $plan['quota'] === null ? null : $this->quotaMessage($plan['quota']),
        ]);
    }

    public function open(Request $request, Album $album, RawIntake $intake): JsonResponse
    {
        $this->requireRaw($album);
        $files = DeclaredFile::listFrom($request->input('files'), (int) config('ftdsk.raw.batch_size'));

        try {
            $opened = $intake->open($album, $files);
        } catch (AlbumBlocked) {
            abort(403, __('ftdsk.blocked.upload_forbidden'));
        } catch (QuotaExceeded $e) {
            return response()->json(['quota' => $this->quotaMessage($e)], 422);
        }

        return response()->json([
            'files' => array_map(fn (array $item) => $this->verdictJson($item['verdict']) + ($item['raw'] === null ? [] : [
                'raw' => $item['raw']->id,
                'url' => $item['url'],
                // Kartu su nuoroda, ne puslapio nustatymuose: jungiklį perjungus atidarytas puslapis gauna tai, kas pasirašyta.
                'headers' => (object) app(OriginalStore::class)->uploadHeaders(),
                'expires_at' => $item['raw']->upload_expires_at->toIso8601String(),
            ]), $opened),
        ]);
    }

    /**
     * Naršyklė praneša, kad failas įkeltas; serveris pats patikrina objektą.
     */
    public function uploaded(Request $request, Album $album, RawFile $raw, RawTransitions $transitions, StoredContent $content): JsonResponse
    {
        abort_unless($raw->album_id === $album->id, 404);
        abort_if($album->blocked_at !== null, 403, __('ftdsk.blocked.upload_forbidden'));
        $checksum = StoredContent::declaredChecksum($request);

        try {
            // Objektas – anksčiau įkeltas failas, ir jis priimamas; naršyklei pasakoma, kad jos failas neįkeltas.
            $raw = $transitions->confirmUpload($raw);

            if ($checksum !== null && $raw->deleted_at === null && $content->differsFor($album->account_id, $raw->original_key, $raw->sha256, $checksum)) {
                return response()->json(['status' => 'different']);
            }
        } catch (OriginalStoreUnavailable $e) {
            report($e);

            return response()->json(['status' => 'uploading'], 503);
        }

        return response()->json(['status' => match (true) {
            $raw->deleted_at !== null => 'rejected',
            $raw->uploaded_at !== null => 'ready',
            default => 'uploading',
        }]);
    }

    private function requireRaw(Album $album): void
    {
        abort_if($album->blocked_at !== null, 403, __('ftdsk.blocked.upload_forbidden'));
        abort_if(Limits::for($album->account)->rawQuotaBytes() === 0, 403, __('ftdsk.raw.plus_only'));
    }

    /**
     * @return array<string, string>
     */
    private function verdictJson(RawVerdict $verdict): array
    {
        return ['name' => $verdict->file->name, 'status' => $verdict->status]
            + array_filter([
                'reason' => $verdict->reason,
                'stored_as' => in_array($verdict->storedName, ['', $verdict->file->name], true) ? null : $verdict->storedName,
                'sha256' => $verdict->sha256,
            ], fn (?string $value) => $value !== null);
    }

    private function quotaMessage(QuotaExceeded $e): string
    {
        return __('ftdsk.raw.quota', [
            'limit' => Number::fileSize($e->limitBytes, precision: 1),
            'used' => Number::fileSize($e->usedBytes, precision: 1),
            'requested' => Number::fileSize($e->requestedBytes, precision: 1),
        ]);
    }
}
