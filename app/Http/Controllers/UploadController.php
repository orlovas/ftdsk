<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Exceptions\AlbumBlocked;
use App\Exceptions\QuotaExceeded;
use App\Http\CurrentDevice;
use App\Media\MediaRegistry;
use App\Models\Album;
use App\Models\Photo;
use App\Services\GalleryShare;
use App\Services\UploadCompletion;
use App\Services\UploadIntake;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Support\DisplayTime;
use App\Support\Limits;
use App\Uploads\DeclaredFile;
use App\Uploads\StoredContent;
use App\Uploads\Verdict;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;

/**
 * Įkėlimo ekranas ir jo užklausos. Failų baitai per šį valdiklį neina (4 invariantas):
 * naršyklė gauna pasirašytą nuorodą ir kelia tiesiai į saugyklą.
 */
class UploadController extends Controller
{
    public function __construct(private readonly GalleryShare $shares) {}

    /**
     * Tuščias ekranas: albumo dar nėra, jis atsiras nutempus aplanką.
     */
    public function create(Request $request): View
    {
        return $this->screen($request, null);
    }

    public function show(Request $request, Album $album): View
    {
        return $this->screen($request, $album);
    }

    /**
     * Ar nuoroda jau veikia: to klausia įkėlimo ekranas, kol galerija nepaskelbta.
     */
    public function share(Album $album): JsonResponse
    {
        return response()->json($this->shares->of($album));
    }

    /**
     * Kuriuos nutempto aplanko failus reikia kelti ir ar jie telpa į limitą. Nieko nekeičia.
     */
    public function plan(Request $request, Album $album, UploadIntake $intake): JsonResponse
    {
        $files = DeclaredFile::listFrom($request->input('files'), (int) config('ftdsk.upload.max_plan_files'));

        try {
            $plan = $intake->plan($album, $files);
        } catch (AlbumBlocked) {
            abort(403, __('ftdsk.blocked.upload_forbidden'));
        }

        return response()->json([
            'files' => array_map(fn (Verdict $verdict) => $this->verdictJson($verdict), $plan['verdicts']),
            'quota' => $plan['quota'] === null ? null : $this->quotaMessage($plan['quota']),
        ]);
    }

    /**
     * Porcija pasirašytų nuorodų (D-026).
     */
    public function open(Request $request, Album $album, UploadIntake $intake): JsonResponse
    {
        $files = DeclaredFile::listFrom($request->input('files'), (int) config('ftdsk.upload.batch_size'));

        try {
            $opened = $intake->open($album, $files);
        } catch (AlbumBlocked) {
            abort(403, __('ftdsk.blocked.upload_forbidden'));
        } catch (QuotaExceeded $e) {
            return response()->json(['quota' => $this->quotaMessage($e)], 422);
        }

        return response()->json([
            'files' => array_map(fn (array $item) => $this->verdictJson($item['verdict']) + ($item['photo'] === null ? [] : [
                'photo' => $item['photo']->id,
                'url' => $item['url'],
                // Kartu su nuoroda, ne puslapio nustatymuose: jungiklį perjungus atidarytas puslapis gauna tai, kas pasirašyta.
                'headers' => (object) app(OriginalStore::class)->uploadHeaders(),
                'expires_at' => $item['photo']->upload_expires_at->toIso8601String(),
            ]), $opened),
            'progress' => $this->progress($album),
        ]);
    }

    /**
     * Naršyklė praneša, kad failas įkeltas; serveris pats patikrina objektą saugykloje (D-027).
     */
    public function uploaded(Request $request, Album $album, Photo $photo, UploadCompletion $completion): JsonResponse
    {
        abort_unless($photo->album_id === $album->id, 404);
        abort_if($album->blocked_at !== null, 403, __('ftdsk.blocked.upload_forbidden'));
        $checksum = StoredContent::declaredChecksum($request);

        try {
            ['photo' => $photo, 'different' => $different] = $completion->complete($photo, $checksum);
        } catch (OriginalStoreUnavailable $e) {
            report($e);

            // Būsena nepakeista: naršyklė pakartos, o jei ne – nuotrauką patikrins šlavėjas.
            return response()->json(['status' => $photo->status->value], 503);
        }

        if ($different) {
            return response()->json([
                'status' => $photo->status->value,
                'stored' => false,
                'different' => true,
                // Nepriimta eilutė: tas pats failas keliamas iš naujo ir gauna naują raktą.
                'retry' => ! $photo->status->isStored(),
                'progress' => $this->progress($album),
            ]);
        }

        return response()->json([
            'status' => $photo->status->value,
            'stored' => $photo->status->isStored() && $photo->deleted_at === null,
            'progress' => $this->progress($album),
        ]);
    }

    private function screen(Request $request, ?Album $album): View
    {
        $accountLimits = Limits::for(CurrentDevice::of($request)->account);
        $limits = (array) config('ftdsk.upload');

        return view('app.upload', [
            'title' => $album === null ? __('ftdsk.upload.title') : $album->title,
            'maxMegabytes' => intdiv($accountLimits->maxFileBytes(), 1024 * 1024),
            'access' => $album === null ? null : [
                'url' => route('app.albums.access', ['album' => $album->id]),
                'label' => __('ftdsk.access.link', ['mode' => ($album->access_mode ?? AccessMode::Closed)->label()]),
            ],
            'orderUrl' => $album === null ? null : route('app.albums.order', ['album' => $album->id]),
            'guestsUrl' => $album === null ? null : route('app.albums.guests', ['album' => $album->id]),
            'detailsUrl' => $album === null ? null : route('app.albums.details', ['album' => $album->id]),
            'photosUrl' => $album === null ? null : route('app.albums.photos', ['album' => $album->id]),
            'deleteUrl' => $album === null ? null : route('app.albums.delete', ['album' => $album->id]),
            'coverUrl' => $album === null ? null : route('app.albums.cover', ['album' => $album->id]),
            // RAW: tik ftdsk+, o pasibaigus planui – kol dar yra failų.
            'rawUrl' => $album !== null && ($accountLimits->rawQuotaBytes() > 0 || $album->rawFiles()->whereNull('purged_at')->exists())
                ? route('app.albums.raw', ['album' => $album->id]) : null,
            // Operatoriaus blokavimas (D-272): data ir priežastis, kaip laiške fotografui.
            'blocked' => $album?->blocked_at === null ? null : __('ftdsk.blocked.owner', [
                'date' => DisplayTime::format($album->blocked_at),
                'reason' => (string) $album->blocked_reason,
                'email' => (string) config('ftdsk.landing.contact_email'),
            ]),
            // Viskas, ko reikia public/js/upload.js ir share.js: jokių tekstų ar skaičių pačiuose scenarijuose.
            'config' => [
                'album' => $album === null ? null : ['id' => $album->id, 'title' => $album->title],
                'progress' => $album === null ? null : $this->progress($album),
                'csrf' => csrf_token(),
                'locale' => app()->getLocale(),
                'urls' => [
                    'createAlbum' => route('app.albums.store'),
                    'album' => route('app.albums.show', ['album' => '__ALBUM__']),
                    'plan' => route('app.albums.uploads.plan', ['album' => '__ALBUM__']),
                    'open' => route('app.albums.uploads.open', ['album' => '__ALBUM__']),
                    'uploaded' => route('app.albums.photos.uploaded', ['album' => '__ALBUM__', 'photo' => '__PHOTO__']),
                ],
                'limits' => [
                    'maxFileBytes' => $accountLimits->maxFileBytes(),
                    'extensions' => MediaRegistry::current()->extensions(),
                    'batchSize' => (int) $limits['batch_size'],
                    'maxFiles' => (int) $limits['max_plan_files'],
                    'parallel' => (int) $limits['parallel'],
                    'retryDelaysSeconds' => $limits['retry_delays_seconds'],
                    'urlReuseMarginMinutes' => (int) $limits['url_reuse_margin_minutes'],
                    'restoreMaxTotalBytes' => (int) $limits['restore_max_total_bytes'],
                ],
                'texts' => __('ftdsk.upload') + ['uploading' => __('ftdsk.status.uploading')],
                'share' => $album === null ? null : $this->shares->of($album),
                'shareTexts' => __('ftdsk.share.copying'),
                'shareCheckSeconds' => (int) config('ftdsk.share.check_every_seconds'),
            ],
        ]);
    }

    /**
     * @return array{name: string, status: string, reason?: string, keep_as?: string, upload_as?: string}
     */
    private function verdictJson(Verdict $verdict): array
    {
        return ['name' => $verdict->file->name, 'status' => $verdict->status]
            + array_filter(
                ['reason' => $verdict->reason, 'keep_as' => $verdict->keepAs, 'upload_as' => $verdict->uploadAs],
                fn (?string $value) => $value !== null,
            );
    }

    private function quotaMessage(QuotaExceeded $e): string
    {
        return __('ftdsk.upload.quota', [
            'limit' => Number::fileSize($e->limitBytes, precision: 1),
            'used' => Number::fileSize($e->usedBytes, precision: 1),
            'requested' => Number::fileSize($e->requestedBytes, precision: 1),
        ]);
    }

    /**
     * Kiek albume jau priimta, kiek dar keliama ir kurių failų įkelti nepavyko.
     *
     * @return array{stored: int, stored_bytes: int, uploading: int, failed: list<string>}
     */
    private function progress(Album $album): array
    {
        $photos = $album->photos()->whereNull('deleted_at');

        return [
            'stored' => (clone $photos)->whereIn('status', PhotoStatus::stored())->count(),
            'stored_bytes' => (int) (clone $photos)->whereIn('status', PhotoStatus::stored())->sum('bytes'),
            'uploading' => (clone $photos)->where('status', PhotoStatus::Uploading)->count(),
            'failed' => array_values((clone $photos)->where('status', PhotoStatus::Failed)
                ->orderBy('original_name')
                ->limit(200)
                ->pluck('original_name')
                ->all()),
        ];
    }
}
