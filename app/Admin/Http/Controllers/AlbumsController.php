<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Models\Album;
use App\Support\DisplayTime;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * C2: albumų sąrašas administravimui (ADR-B17, D-198). Tik skaito. Būsenos žodžiai ir nuotraukų
 * skaičiai – tie patys kaip fotografo kabinete: Album::state() ir Album::withPhotoCounts().
 */
class AlbumsController
{
    public function __invoke(): View
    {
        $albums = $this->albums();
        $none = (string) __('admin.albums.none');

        $rows = [];
        foreach ($albums as $album) {
            $rows[] = [
                $album->account->slug ?? $none,
                $album->title,
                $album->state()?->label() ?? $none,
                $this->photoCounts($album),
                DisplayTime::format($album->published_at) ?? $none,
                DisplayTime::format($album->trashed_at) ?? $none,
                $album->access_mode?->label() ?? $none,
                (string) $album->epoch,
                DisplayTime::format($album->created_at) ?? $none,
            ];
        }

        return view('admin.albums', [
            'columns' => [
                __('admin.albums.column.account'),
                __('admin.albums.column.title'),
                __('admin.albums.column.state'),
                __('admin.albums.column.photos'),
                __('admin.albums.column.published'),
                __('admin.albums.column.trashed'),
                __('admin.albums.column.access'),
                __('admin.albums.column.epoch'),
                __('admin.albums.column.created'),
            ],
            'rows' => $rows,
            'paginator' => $albums,
        ]);
    }

    /**
     * Naujausi viršuje, po 50 eilučių.
     *
     * @return LengthAwarePaginator<int, Album>
     */
    private function albums(): LengthAwarePaginator
    {
        // withPhotoCounts() skaičiai – subužklausos su ryšiais; select() po jų ištrintų ir stulpelius,
        // ir ryšius. Todėl atvirkščiai: aiškūs stulpeliai (brifo 2 taisyklė, be maišų) plius skaičių
        // išraiškos iš withPhotoCounts() per viešus addSelect() / addBinding().
        $counts = Album::withPhotoCounts()->getQuery();

        $query = Album::query()->select([
            'id', 'account_id', 'title', 'published_at', 'trashed_at', 'access_mode', 'epoch', 'created_at',
        ]);

        foreach ($counts->columns ?? [] as $column) {
            if ($column instanceof Expression) {
                $query->addSelect($column);
            }
        }
        $query->addBinding($counts->bindings['select'], 'select');

        return $query
            ->with(['account' => fn (BelongsTo $account) => $account->select(['id', 'slug'])])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);
    }

    /**
     * Nuotraukų skaičiai pagal būseną vienoje eilutėje. Žodžiai – tie patys kaip kabinete
     * (lang/lt/ftdsk.php „status“); „Be kopijos“ – paruoštos be archived_at, „Problemos“ – failed ir rejected.
     */
    private function photoCounts(Album $album): string
    {
        return implode(' · ', [
            __('ftdsk.status.uploading').' '.(int) $album->photos_uploading,
            __('ftdsk.status.processing').' '.(int) $album->photos_processing,
            __('ftdsk.status.ready').' '.(int) $album->photos_ready,
            __('admin.albums.unarchived').' '.(int) $album->photos_unarchived,
            __('admin.albums.problem').' '.(int) $album->photos_problem,
        ]);
    }
}
