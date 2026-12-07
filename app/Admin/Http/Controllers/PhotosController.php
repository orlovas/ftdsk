<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * C3: nuotraukų sąrašas administravimui (ADR-B17, D-198). Tik skaito, failų nerodo ir neduoda.
 * Filtrai: ?status= (būsena) ir ?stuck=1 („Užstrigo“). Užstrigimo semantika – ta pati kaip operacinėse
 * komandose: SweepUploads (uploading su pasibaigusiu upload_expires_at) ir ProcessPending (processing
 * ilgiau nei ftdsk.processing.stuck_after_minutes pagal updated_at); deleted_at pažymėtos neužstringa.
 * Kursornis puslapiavimas po 50: ULID id chronologinis, naujausi viršuje.
 */
final class PhotosController
{
    public function __invoke(Request $request): View
    {
        // Nežinoma būsena ar sąrašas vietoj teksto – kaip be filtro, ne klaida (kaip /admin/log).
        $filter = $request->query('status');
        $status = is_string($filter) ? PhotoStatus::tryFrom($filter) : null;
        $stuck = $request->query('stuck') === '1';

        $photos = Photo::query()
            ->select(['id', 'album_id', 'original_name', 'bytes', 'status', 'sha256', 'archived_at', 'deleted_at', 'created_at'])
            ->with(['album' => fn (BelongsTo $album) => $album->select(['id', 'title'])])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($stuck, fn ($query) => $this->whereStuck($query))
            ->orderByDesc('id')
            ->cursorPaginate(PageSize::ROWS)
            ->withQueryString();

        $none = (string) __('admin.photos.none');

        // Filtrui – tie patys žodžiai kaip lentelėje: ftdsk.status failed/rejected neturi.
        $statuses = [];
        foreach (PhotoStatus::cases() as $case) {
            $statuses[$case->value] = $this->statusWord($case);
        }

        $rows = [];
        foreach ($photos as $photo) {
            $rows[] = [
                $photo->album->title,
                $photo->original_name,
                $photo->bytes !== null ? (string) $photo->bytes : $none,
                $this->statusWord($photo->status),
                $photo->sha256 !== null ? substr($photo->sha256, 0, 12) : $none,
                DisplayTime::format($photo->archived_at) ?? $none,
                DisplayTime::format($photo->deleted_at) ?? $none,
                DisplayTime::format($photo->created_at) ?? $none,
            ];
        }

        return view('admin.photos', [
            'statuses' => $statuses,
            'current' => $status?->value,
            'stuck' => $stuck,
            'columns' => [
                __('admin.photos.column.album'),
                __('admin.photos.column.name'),
                __('admin.photos.column.bytes'),
                __('admin.photos.column.status'),
                __('admin.photos.column.sha256'),
                __('admin.photos.column.archived'),
                __('admin.photos.column.deleted'),
                __('admin.photos.column.created'),
            ],
            'rows' => $rows,
            'paginator' => $photos,
        ]);
    }

    /**
     * Būsenos žodžiai – tie patys kaip kabinete (lang/lt/ftdsk.php „status“). Failed ir rejected
     * ten atskirų žodžių neturi (kabinete tai problemų sąrašas), todėl administravimo žodžiai – lang/lt/admin.php.
     */
    private function statusWord(PhotoStatus $status): string
    {
        return match ($status) {
            PhotoStatus::Failed => (string) __('admin.photos.status.failed'),
            PhotoStatus::Rejected => (string) __('admin.photos.status.rejected'),
            default => (string) __('ftdsk.status.'.$status->value),
        };
    }

    /**
     * „Užstrigo“: uploading su pasibaigusiu įkėlimo laiku arba processing per senai paskutinį kartą
     * pajudinta (updated_at). Ribos – iš esamų operacinių komandų, ne naujas skaičius.
     *
     * @param  Builder<Photo>  $query
     */
    private function whereStuck(Builder $query): void
    {
        $minutes = (int) config('ftdsk.processing.stuck_after_minutes');

        $query->whereNull('deleted_at')->where(function ($inner) use ($minutes): void {
            $inner->where(fn ($q) => $q->where('status', PhotoStatus::Uploading)->where('upload_expires_at', '<=', Carbon::now()))
                ->orWhere(fn ($q) => $q->where('status', PhotoStatus::Processing)->where('updated_at', '<=', Carbon::now()->subMinutes($minutes)));
        });
    }
}
