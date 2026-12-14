<?php

namespace App\Http\Controllers\Api;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Exceptions\QuotaExceeded;
use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use App\Http\CurrentApiToken;
use App\Media\MediaRegistry;
use App\Models\Album;
use App\Models\Photo;
use App\Services\UploadCompletion;
use App\Services\UploadIntake;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Uploads\DeclaredFile;
use App\Uploads\StoredContent;
use App\Uploads\Verdict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Įkėlimas iš įskiepio tuo pačiu keliu kaip naršyklėje. Failų baitai per programą neina (4 invariantas):
 * įskiepis gauna pasirašytą nuorodą, kelia į saugyklą ir praneša „complete“.
 */
class UploadController extends Controller
{
    private const REJECTIONS = ['type' => 'unsupported_format', 'empty' => 'empty_file', 'size' => 'file_too_large'];

    public function __construct(private readonly UploadIntake $intake) {}

    public function store(Request $request, Album $album, OriginalStore $originals): JsonResponse
    {
        if (CurrentApiToken::of($request)->account->effectivePlan() !== Plan::Plus) {
            throw new ApiError('plan_required', 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string'],
            'size' => ['required', 'integer', 'min:0'],
            'replace_photo_id' => ['nullable', 'string', 'ulid'],
        ]);
        $sha256 = StoredContent::declaredChecksum($request);
        $file = DeclaredFile::listFrom([['name' => $data['name'], 'size' => (int) $data['size']]], 1)[0];

        try {
            $item = isset($data['replace_photo_id'])
                ? $this->replacing($album, $file, $data['replace_photo_id'], $sha256)
                : $this->adding($album, $file);
        } catch (QuotaExceeded) {
            throw new ApiError('quota_exceeded', 422);
        }

        $verdict = $item['verdict'];

        if ($verdict->status === Verdict::REJECTED) {
            throw new ApiError(self::REJECTIONS[$verdict->reason], 422);
        }

        $photo = $item['photo'] ?? $verdict->existing;
        abort_if($photo === null, 404);

        return response()->json($this->described($photo) + [
            'upload' => $item['url'] === null ? null : [
                'url' => $item['url'],
                'headers' => (object) $originals->uploadHeaders(),
                'expires_at' => $photo->upload_expires_at->toIso8601String(),
            ],
        ], $item['url'] === null ? 200 : 201);
    }

    public function complete(Request $request, Album $album, string $photo, UploadCompletion $completion): JsonResponse
    {
        $row = $album->photos()->whereNull('deleted_at')->find($photo);
        abort_if($row === null, 404);

        try {
            $result = $completion->complete($row, StoredContent::declaredChecksum($request));
        } catch (OriginalStoreUnavailable $e) {
            report($e);

            throw new ApiError('storage_unavailable', 503);
        }

        if ($result['different']) {
            throw new ApiError('checksum_mismatch', 409);
        }

        if (in_array($result['photo']->status, [PhotoStatus::Failed, PhotoStatus::Rejected], true)) {
            throw new ApiError('upload_failed', 422);
        }

        return response()->json($this->described($result['photo']));
    }

    /**
     * Nauja nuotrauka. Užimtu vardu kitas failas nieko nepakeičia – įkeliamas šalia numeruotu vardu (D-357,
     * „palikti abi“); pakeisti galima tik nurodžius replace_photo_id.
     *
     * @return array{verdict: Verdict, photo: Photo|null, url: string|null}
     *
     * @throws QuotaExceeded
     */
    private function adding(Album $album, DeclaredFile $file): array
    {
        $planned = $this->intake->plan($album, [$file])['verdicts'][0];

        if ($planned->status !== Verdict::UPLOAD) {
            return ['verdict' => $planned, 'photo' => null, 'url' => null];
        }

        $name = $planned->keepAs ?? $planned->uploadAs;

        return $this->intake->open($album, [$name === null ? $file : new DeclaredFile($name, $file->size)])[0];
    }

    /**
     * Pakartotinis publikavimas: naujas failas gauna senosios vardą, todėl priimtas ją pakeičia (D-128) ir perima
     * vietą bei viršelį.
     *
     * @return array{verdict: Verdict, photo: Photo|null, url: string|null}
     *
     * @throws QuotaExceeded
     */
    private function replacing(Album $album, DeclaredFile $file, string $photoId, ?string $sha256): array
    {
        $old = $album->photos()->whereNull('deleted_at')->find($photoId);
        abort_if($old === null, 404);

        $types = MediaRegistry::current();

        if ($types->contentType($file->extension()) !== $types->contentType(strtolower(pathinfo($old->original_name, PATHINFO_EXTENSION)))) {
            throw new ApiError('extension_mismatch', 422);
        }

        if ($sha256 !== null && $old->sha256 === $sha256 && $old->status->isStored()) {
            return ['verdict' => Verdict::done($file, $old), 'photo' => null, 'url' => null];
        }

        return $this->intake->open($album, [new DeclaredFile($old->original_name, $file->size)], replace: true)[0];
    }

    /**
     * @return array{photo_id: string, name: string, state: string}
     */
    private function described(Photo $photo): array
    {
        return ['photo_id' => $photo->id, 'name' => $photo->original_name, 'state' => $photo->status->value];
    }
}
